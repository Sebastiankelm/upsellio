<?php
if (PHP_SAPI !== 'cli') { exit(1); }
define('ABSPATH', __DIR__);
$caps = []; $multi = false; $super = false; $actions = [];
function current_user_can($cap) { return !empty($GLOBALS['caps'][$cap]); }
function is_multisite() { return $GLOBALS['multi']; }
function is_super_admin() { return $GLOBALS['super']; }
function add_action($name, $handler) { $GLOBALS['actions'][$name] = $handler; }
function wp_die($message, ...$args) { throw new RuntimeException($message); }
function check_admin_referer($action) { throw new RuntimeException('nonce check reached'); }
require __DIR__ . '/../tools/source-recovery/upsellio-source-recovery/upsellio-source-recovery.php';
function check($ok, $msg) { if (!$ok) { throw new RuntimeException($msg); } }
check(!ups_source_recovery_allowed(), 'anonymous access');
check(count($actions) === 2 && isset($actions['admin_post_ups_source_recovery_download']) && !isset($actions['admin_post_nopriv_ups_source_recovery_download']), 'unexpected hooks');
$_SERVER['REQUEST_METHOD'] = 'POST';
try { ups_source_recovery_download(); throw new LogicException('anonymous POST allowed'); } catch (RuntimeException $e) { check($e->getMessage() === 'Forbidden', 'anonymous POST rejected too late'); }
$caps = ['manage_options'=>true]; check(!ups_source_recovery_allowed(), 'plugin capability missing');
$caps['activate_plugins'] = true; $multi = true; check(!ups_source_recovery_allowed(), 'multisite non-superadmin');
$super = true; check(ups_source_recovery_allowed(), 'superadmin denied');
$_SERVER['REQUEST_METHOD'] = 'GET';
try { ups_source_recovery_download(); throw new LogicException('GET allowed'); } catch (RuntimeException $e) { check($e->getMessage() === 'Forbidden', 'GET rejected too late'); }
$_SERVER['REQUEST_METHOD'] = 'POST';
try { ups_source_recovery_download(); throw new LogicException('no nonce check'); } catch (RuntimeException $e) { check($e->getMessage() === 'nonce check reached', 'nonce not checked'); }
check(isset($argv[1]) && is_dir($argv[1]) && count(scandir($argv[1])) === 2, 'empty fixture directory required');
$base = $argv[1];
$plugin = $base . '/plugins/upsellio-devops-bridge';
$theme = $base . '/themes/upsellio';
mkdir($plugin . '/assets', 0700, true); mkdir($plugin . '/backups'); mkdir($theme . '/inc/crm-app', 0700, true); mkdir($base . '/plugins/unrelated');
file_put_contents($plugin . '/main.php', '<?php // test source');
file_put_contents($plugin . '/assets/site.js', 'const x = 1;');
file_put_contents($plugin . '/.env', 'excluded');
file_put_contents($plugin . '/config.php', 'excluded');
file_put_contents($plugin . '/backups/old.php', 'excluded');
file_put_contents($base . '/plugins/unrelated/other.php', 'excluded');
file_put_contents($theme . '/inc/crm-app/render.php', '<?php // render');
file_put_contents($theme . '/header.php', '<?php // header');
file_put_contents($base . '/outside.php', 'excluded');
symlink($base . '/outside.php', $plugin . '/escape.php');
symlink($base . '/outside.php', $theme . '/functions.php');
$i = ups_source_recovery_collect($base . '/plugins', $base . '/themes');
check(count($i['files']) === 4, 'wrong source count');
check(in_array('themes/upsellio/functions.php', $i['missing'], true), 'unsafe theme link not reported');
check($i['excluded_entries'] >= 4, 'exclusion count wrong');
$m = ups_source_recovery_build($base . '/source.zip', $i);
check(count($m['files']) === 4, 'manifest count wrong');
check((fileperms($base . '/source.zip') & 0777) === 0600, 'archive not private');
try { ups_source_recovery_build($base . '/source.zip', $i); throw new LogicException('overwrite allowed'); } catch (RuntimeException $e) { check($e->getMessage() === 'Archive target already exists.', 'unexpected failure'); }
$zip = new PharData($base . '/source.zip');
$stored = json_decode($zip['manifest.json']->getContent(), true, 512, JSON_THROW_ON_ERROR);
check(count($zip) === 5 && $stored === $m, 'archive inventory mismatch');
foreach ($stored['files'] as $name => $record) {
    $b = $zip[$name]->getContent();
    check(strlen($b) === $record['bytes'] && hash('sha256', $b) === $record['sha256']
        && sha1('blob ' . strlen($b) . "\0" . $b) === $record['git_blob_sha1'], 'archive hash mismatch');
}
echo "Source recovery fixture passed\n";
