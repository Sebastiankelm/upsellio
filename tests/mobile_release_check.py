"""Offline regression for the V3 header. No network or production writes."""
from pathlib import Path
import hashlib
import shutil
import subprocess
import tempfile
import zipfile
import json

ROOT = Path(__file__).resolve().parents[1]
SLUG = 'upsellio-mobile-contact'
SOURCE = ROOT / 'tools/deploy/packages/upsellio-mobile-contact/upsellio-mobile-contact.php'
FIXTURE = '''<!doctype html><meta charset=utf-8><style>
body{margin:0;font:16px Arial}*{box-sizing:border-box} .navm{display:none}
@media(max-width:1100px){.navm{display:inline-flex}}
@media(max-width:760px){#ups-v3-directory-nav .hide-s,.sc-host header a[href^="tel:"],.sc-host .chip-dec:not(.side-mock){display:none!important} #ups-v3-directory-nav>div:first-child{padding:0 20px!important;gap:12px!important}}
</style><div class=sc-host><header id=ups-v3-directory-nav><div style="padding:0 32px;min-height:76px;display:flex;align-items:center;gap:32px"><a><span class=ups-v3-brandmark style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><svg width=36 height=36></svg><span style="font-size:23px;font-weight:600">upsellio</span></span></a><nav style="display:none"></nav><div style="margin-left:auto;display:flex;align-items:center;gap:18px"><a class="hide-s ups-shared-phone" href="tel:+48575522595" style="display:inline-flex;gap:8px;font-size:15px"><svg width=16 height=16></svg>575 522 595</a><span class=hide-s><a class=btn href="/kontakt/" style="display:inline-flex;white-space:nowrap;padding:0 22px;font-weight:600;font-size:16px;min-height:48px;border:1.5px solid">Umów diagnozę</a></span><button class=navm style="width:48px;height:48px">☰</button></div></div></header><section id=o-mnie><div class=photo-frame style="margin:20px;position:relative;aspect-ratio:4/5"><div class="float chip-dec" style="position:absolute;right:-20px;top:32px;display:flex;padding:12px 14px">Odpowiadam w 24h</div></div></section></div>'''


def verify_mobile_release():
    php = SOURCE.read_bytes()
    with tempfile.TemporaryDirectory() as work:
        archive = Path(work) / (SLUG + '.zip')
        with zipfile.ZipFile(archive, 'w') as package:
            entry = zipfile.ZipInfo(SLUG + '/' + SOURCE.name)
            entry.external_attr = 0o100644 << 16
            package.writestr(entry, php)
        digest = hashlib.sha256(archive.read_bytes()).hexdigest()
        subprocess.run(['python3', str(ROOT / 'tools/deploy/audit-plugin-package.py'),
                        str(archive), '--slug', SLUG, '--version', '1.0.0',
                        '--sha256', digest], check=True)
        subprocess.run(['php', '-n', '-l', str(SOURCE)], check=True)
        chrome = shutil.which('google-chrome') or shutil.which('chromium')
        if not chrome:
            raise RuntimeError('Chrome required for the mobile layout check')
        page = Path(work) / 'layout.html'
        style = php.decode().split('<style', 1)[1].split('>', 1)[1].split('</style>', 1)[0]
        page.write_text('<!doctype html><body><script>const fixture=' + json.dumps(FIXTURE)
                        + ';const css=' + json.dumps(style) + ';' + CHECK + '</script>')
        result = subprocess.run([chrome, '--headless', '--disable-gpu', '--no-sandbox',
                                 '--user-data-dir=' + work + '/profile', '--dump-dom', page.as_uri()],
                                capture_output=True, text=True, timeout=40, check=True)
        if 'data-layout="pass"' not in result.stdout:
            raise AssertionError(result.stdout[:700] + result.stderr[-400:])


CHECK = """
for (const w of [320,359,360,374,375,390,399,400,430,760,761,768,1024,1440]) {
    const frame = document.createElement('iframe');
    frame.width = w;
    frame.height = 1200;
    document.body.append(frame);
    const doc = frame.contentDocument;
    doc.open();
    doc.write(fixture);
    doc.close();
    const boxes = () => ['.ups-v3-brandmark','.ups-shared-phone','.btn','.navm','.float']
        .map(q => doc.querySelector(q).getBoundingClientRect().toJSON());
    const before = boxes();
    doc.head.appendChild(doc.createElement('style')).textContent = css;
    const after = boxes();
    document.body.dataset.width = w;
    document.body.dataset.coords = JSON.stringify(after.map(b => [b.x,b.y,b.width,b.height]));
    if (w > 760) {
        if (JSON.stringify(before) !== JSON.stringify(after)) throw Error('desktop changed');
    } else {
        if (after.some(b => b.x < 0 || b.right > w || !b.width)) throw Error('clipped');
        if (after.slice(1,4).some(b => b.width < 44 || b.height < 44)) throw Error('target');
        if (after.slice(0,3).some((b,i) => b.right > after[i+1].left)) throw Error('wrap');
    }
    frame.remove();
}
document.body.dataset.layout = 'pass';
"""
