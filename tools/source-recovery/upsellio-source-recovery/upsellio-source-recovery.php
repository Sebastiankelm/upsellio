<?php
/**
 * Plugin Name: Upsellio Source Recovery
 * Description: Administrator-only, local download of a bounded set of source files for reconciliation. No REST, deployment or database export.
 * Version: 0.1.0
 */
if (!defined('ABSPATH')) { exit; }

function ups_source_recovery_allowed() {
    return current_user_can('manage_options') && current_user_can('activate_plugins')
        && (!is_multisite() || is_super_admin());
}
function ups_source_recovery_plugin_slugs() {
    return ['upsellio-devops-bridge', 'upsellio-v3-production', 'upsellio-v3-preview',
        'upsellio-crm-oneshot', 'upsellio-crm-release', 'upsellio-offer-release',
        'upsellio-definitions-seo', 'upsellio-rank-math-draft-audit',
        'upsellio-rank-math-native-audit', 'upsellio-rankmath-bridge',
        'upsellio-cdd6ea4bf4f8f5dc541bf89c070b74de9075b808'];
}
function ups_source_recovery_theme_paths() {
    return ['functions.php', 'header.php', 'home.php', 'ups-blog-core.php',
        'template-home-v2.php', 'template-blog-v4.php', 'template-blog-v4-alt.php',
        'template-kontakt-v5.php', 'inc/routing.php', 'inc/crm-app/render.php',
        'inc/offer-landing.php', 'inc/offers.php'];
}
function ups_source_recovery_allowed_name($name, $directory) {
    if ($name === '' || $name[0] === '.' || strpos($name, '\\') !== false || preg_match('/[\x00-\x1f\x7f]/', $name) || preg_match('/(?:backup|credential|secret|password|token|private|(?:^|[-_.])config(?:$|[-_.]))/i', $name)) { return false; }
    if ($directory) { return !in_array(strtolower($name), ['cache','logs','log','tmp','temp','uploads','node_modules','.git','worktrees'], true); }
    return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)),
        ['php','js','mjs','cjs','css','scss','html','json','txt','md','svg','woff','woff2','png','jpg','jpeg','webp','gif','po','mo'], true);
}
function ups_source_recovery_collect($plugins, $themes) {
    $files = []; $missing = []; $excluded = 0;
    $add = static function ($path, $root, $key) use (&$files) {
        $real = realpath($path); $base = realpath($root);
        if (!$real || !$base || is_link($path) || !is_file($real) || !is_readable($real)
            || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) { throw new RuntimeException('Unsafe or unreadable source path.'); }
        if (count($files) >= 2000) { throw new RuntimeException('Source file count limit exceeded.'); }
        $files[$key] = $real;
    };
    foreach (ups_source_recovery_plugin_slugs() as $slug) {
        $root = $plugins . DIRECTORY_SEPARATOR . $slug;
        if (!is_dir($root) || is_link($root)) { $missing[] = 'plugins/' . $slug; continue; }
        $walk = new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static function ($item) use (&$excluded) {
                $ok = !$item->isLink() && ups_source_recovery_allowed_name($item->getFilename(), $item->isDir());
                if (!$ok) { ++$excluded; } return $ok;
            });
        foreach (new RecursiveIteratorIterator($walk) as $item) {
            if (!$item->isFile()) { ++$excluded; continue; }
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), strlen($root) + 1));
            $add($item->getPathname(), $root, 'plugins/' . $slug . '/' . $rel);
        }
    }
    $root = $themes . DIRECTORY_SEPARATOR . 'upsellio';
    if (is_link($root)) { throw new RuntimeException('Theme root is a symlink.'); }
    foreach (ups_source_recovery_theme_paths() as $rel) {
        $path = $root; $safe = true;
        foreach (explode('/', $rel) as $part) { $path .= DIRECTORY_SEPARATOR . $part; if (is_link($path)) { $safe = false; break; } }
        if (!$safe || !is_file($path)) { $missing[] = 'themes/upsellio/' . $rel; continue; }
        $add($path, $root, 'themes/upsellio/' . $rel);
    }
    ksort($files); return ['files'=>$files, 'missing'=>$missing, 'excluded_entries'=>$excluded];
}
function ups_source_recovery_archive_available() { return class_exists('ZipArchive') || class_exists('PharData'); }
function ups_source_recovery_build($target, $inventory) {
    if (file_exists($target) || is_link($target)) { throw new RuntimeException('Archive target already exists.'); }
    $native = class_exists('ZipArchive');
    if ($native) {
        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) { throw new RuntimeException('Cannot open archive.'); }
    } elseif (class_exists('PharData')) { $zip = new PharData($target, 0, null, Phar::ZIP); }
    else { throw new RuntimeException('No ZIP writer available.'); }
    $put = static function ($name, $bytes) use ($zip, $native) {
        if ($native) { if (!$zip->addFromString($name, $bytes)) { throw new RuntimeException('Cannot add source.'); } }
        else { $zip->addFromString($name, $bytes); }
    };
    $manifest = ['schema'=>1, 'created_utc'=>gmdate('c'), 'files'=>[], 'missing'=>$inventory['missing'],
        'excluded_entries'=>$inventory['excluded_entries'], 'scope'=>'selected source only; not a full backup'];
    $total = 0;
    try {
        foreach ($inventory['files'] as $name=>$path) {
            $size = filesize($path);
            if ($size === false || $size > 8 * 1024 * 1024 || $total + $size > 64 * 1024 * 1024) { throw new RuntimeException('Archive size limit exceeded.'); }
            $bytes = file_get_contents($path, false, null, 0, $size + 1);
            if ($bytes === false || strlen($bytes) !== $size) { throw new RuntimeException('Source changed during read.'); }
            $put($name, $bytes);
            $manifest['files'][$name] = ['bytes'=>$size, 'sha256'=>hash('sha256', $bytes), 'git_blob_sha1'=>sha1('blob ' . $size . "\0" . $bytes)];
            $total += $size;
        }
        $put('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if ($native && !$zip->close()) { throw new RuntimeException('Cannot finalize archive.'); }
    } catch (Throwable $e) { if ($native) { @$zip->close(); } throw $e; }
    unset($put, $zip);
    if (!is_file($target) || !chmod($target, 0600)) { throw new RuntimeException('Cannot secure archive.'); }
    return $manifest;
}
function ups_source_recovery_menu() {
    if (ups_source_recovery_allowed()) { add_management_page('Upsellio Source Recovery','Upsellio Source Recovery','manage_options','upsellio-source-recovery','ups_source_recovery_page'); }
}
function ups_source_recovery_page() {
    if (!ups_source_recovery_allowed()) { wp_die('Forbidden', '', ['response'=>403]); }
    echo '<div class="wrap"><h1>Upsellio Source Recovery</h1><p>Private archive of selected plugin and theme source, with SHA-256 manifest. Source may contain confidential information. Do not publish this archive or send it to a public repository. This is not a full backup. No database or credentials are intentionally exported.</p>';
    if (!ups_source_recovery_archive_available()) { echo '<p>No PHP ZIP writer available.</p></div>'; return; }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="ups_source_recovery_download">';
    wp_nonce_field('ups_source_recovery_download'); submit_button('Download private source ZIP'); echo '</form></div>';
}
function ups_source_recovery_download() {
    if (!ups_source_recovery_allowed() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Forbidden', '', ['response'=>403]); }
    check_admin_referer('ups_source_recovery_download');
    if (!ups_source_recovery_archive_available()) { wp_die('No PHP ZIP writer available.'); }
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'ups-src-' . bin2hex(random_bytes(16));
    if (!mkdir($dir, 0700)) { wp_die('Private temporary directory unavailable.'); }
    $tmp = $dir . DIRECTORY_SEPARATOR . 'source.zip';
    register_shutdown_function(static function () use ($tmp, $dir) { @unlink($tmp); @rmdir($dir); });
    try { ups_source_recovery_build($tmp, ups_source_recovery_collect(WP_PLUGIN_DIR, get_theme_root())); }
    catch (Throwable $e) { @unlink($tmp); wp_die('Source export failed. Check source permissions, ZIP support and size limits.'); }
    while (ob_get_level() > 0) { ob_end_clean(); }
    nocache_headers(); header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="upsellio-private-source.zip"');
    header('X-Content-Type-Options: nosniff'); header('Content-Length: ' . filesize($tmp));
    readfile($tmp); @unlink($tmp); @rmdir($dir); exit;
}
add_action('admin_menu', 'ups_source_recovery_menu');
add_action('admin_post_ups_source_recovery_download', 'ups_source_recovery_download');
