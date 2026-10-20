#!/usr/bin/env python3
"""
Generate translations/proteside-for-woocommerce.pot from the plugin sources.

The translations live outside the plugin package: WordPress.org distributes them
through translate.wordpress.org language packs, and the Plugins Team asks plugins
hosted there not to bundle .po/.mo files. The .po files here are the source to
import into translate.wordpress.org (pt_BR, es_ES).

No WP-CLI needed. Scans *.php (except tests/ and tools/) for the WordPress
gettext calls using the plugin text domain, keeps `translators:` comments and
source references, and adds the plugin header strings (Name, Description…).

Usage (from the plugin root):
    python3 tools/make-pot.py
"""
import os
import re
import sys
from datetime import datetime, timezone

ROOT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'proteside-for-woocommerce')
DOMAIN = 'proteside-for-woocommerce'
OUT = os.path.join(os.path.dirname(ROOT), 'translations', DOMAIN + '.pot')
SKIP_DIRS = {'tests', 'tools', 'node_modules', '.git'}

# function( 'msgid' [, 'context'] , 'domain' )
FUNCS_SIMPLE = ('__', '_e', 'esc_html__', 'esc_html_e', 'esc_attr__', 'esc_attr_e')
FUNCS_CTX = ('_x', 'esc_html_x', 'esc_attr_x', '_ex')
STR = r"""(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")"""
CALL_SIMPLE = re.compile(
    r"\b(" + '|'.join(re.escape(f) for f in FUNCS_SIMPLE) + r")\(\s*" + STR + r"\s*,\s*'" + re.escape(DOMAIN) + r"'\s*\)",
    re.S,
)
CALL_CTX = re.compile(
    r"\b(" + '|'.join(re.escape(f) for f in FUNCS_CTX) + r")\(\s*" + STR + r"\s*,\s*" + STR + r"\s*,\s*'" + re.escape(DOMAIN) + r"'\s*\)",
    re.S,
)
TRANSLATORS = re.compile(r"/\*\s*(translators:.*?)\*/", re.S)
HEADERS = [
    ('Plugin Name', 'Plugin Name of the plugin'),
    ('Plugin URI', 'Plugin URI of the plugin'),
    ('Description', 'Description of the plugin'),
    ('Author', 'Author of the plugin'),
    ('Author URI', 'Author URI of the plugin'),
]


def unescape_php(s, quote):
    if quote == "'":
        return s.replace("\\'", "'").replace('\\\\', '\\')
    return (s.replace('\\n', '\n').replace('\\t', '\t').replace('\\"', '"').replace('\\$', '$').replace('\\\\', '\\'))


def po_escape(s):
    return s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n')


def line_of(text, pos):
    return text.count('\n', 0, pos) + 1


def php_files():
    for dirpath, dirnames, filenames in os.walk(ROOT):
        dirnames[:] = sorted(d for d in dirnames if d not in SKIP_DIRS)
        for fn in sorted(filenames):
            if fn.endswith('.php'):
                yield os.path.join(dirpath, fn)


def extract():
    entries = {}  # (ctx, msgid) -> {'refs': [], 'comments': set(), 'format': bool}

    def add(ctx, msgid, ref, comment):
        key = (ctx, msgid)
        e = entries.setdefault(key, {'refs': [], 'comments': [], 'format': False})
        if ref and ref not in e['refs']:
            e['refs'].append(ref)
        if comment and comment not in e['comments']:
            e['comments'].append(comment)
        if re.search(r'%(\d+\$)?[sd]', msgid):
            e['format'] = True

    main = os.path.join(ROOT, DOMAIN + '.php')
    with open(main, encoding='utf-8') as fh:
        head = fh.read(4096)
    for header, comment in HEADERS:
        m = re.search(r'^\s*\*\s*' + re.escape(header) + r':\s*(.+?)\s*$', head, re.M)
        if m:
            add('', m.group(1).strip(), DOMAIN + '.php', comment)

    for path in php_files():
        rel = os.path.relpath(path, ROOT)
        with open(path, encoding='utf-8') as fh:
            text = fh.read()
        comments = [(m.end(), ' '.join(m.group(1).split())) for m in TRANSLATORS.finditer(text)]

        def nearest_comment(pos):
            best = None
            for end, c in comments:
                if end <= pos and pos - end < 400:
                    best = c
            return best

        for m in CALL_SIMPLE.finditer(text):
            raw = m.group(2) if m.group(2) is not None else m.group(3)
            quote = "'" if m.group(2) is not None else '"'
            add('', unescape_php(raw, quote), '%s:%d' % (rel, line_of(text, m.start())), nearest_comment(m.start()))
        for m in CALL_CTX.finditer(text):
            raw = m.group(2) if m.group(2) is not None else m.group(3)
            quote = "'" if m.group(2) is not None else '"'
            ctx_raw = m.group(4) if m.group(4) is not None else m.group(5)
            ctx_quote = "'" if m.group(4) is not None else '"'
            add(unescape_php(ctx_raw, ctx_quote), unescape_php(raw, quote), '%s:%d' % (rel, line_of(text, m.start())), nearest_comment(m.start()))
    return entries


def version():
    with open(os.path.join(ROOT, DOMAIN + '.php'), encoding='utf-8') as fh:
        m = re.search(r'^\s*\*\s*Version:\s*(\S+)', fh.read(4096), re.M)
    return m.group(1) if m else '0.0.0'


def render(entries):
    now = datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%S+00:00')
    out = [
        '# Copyright (C) %d Proteside' % datetime.now().year,
        '# This file is distributed under the GPLv2 or later.',
        'msgid ""',
        'msgstr ""',
        '"Project-Id-Version: Proteside for WooCommerce %s\\n"' % version(),
        '"Report-Msgid-Bugs-To: https://wordpress.org/support/plugin/%s\\n"' % DOMAIN,
        '"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n"',
        '"Language-Team: LANGUAGE <LL@li.org>\\n"',
        '"MIME-Version: 1.0\\n"',
        '"Content-Type: text/plain; charset=UTF-8\\n"',
        '"Content-Transfer-Encoding: 8bit\\n"',
        '"POT-Creation-Date: %s\\n"' % now,
        '"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n"',
        '"X-Generator: tools/make-pot.py\\n"',
        '"X-Domain: %s\\n"' % DOMAIN,
        '',
    ]
    for (ctx, msgid), e in entries.items():
        for c in e['comments']:
            out.append('#. ' + c)
        for r in e['refs']:
            out.append('#: ' + r)
        if e['format']:
            out.append('#, php-format')
        if ctx:
            out.append('msgctxt "%s"' % po_escape(ctx))
        out.append('msgid "%s"' % po_escape(msgid))
        out.append('msgstr ""')
        out.append('')
    return '\n'.join(out)


def main():
    entries = extract()
    os.makedirs(os.path.dirname(OUT), exist_ok=True)
    with open(OUT, 'w', encoding='utf-8') as fh:
        fh.write(render(entries))
    print('%s: %d strings' % (os.path.relpath(OUT, ROOT), len(entries)))
    if '--list' in sys.argv:
        for (ctx, msgid) in entries:
            print(repr(msgid))


if __name__ == '__main__':
    main()
