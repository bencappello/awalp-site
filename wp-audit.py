#!/usr/bin/env python3
"""Audit an AWALP WordPress site via REST API. Writes awalp-site-audit.md."""
import subprocess, json, os, sys
from datetime import datetime

def load_cfg():
    cfg = {}
    with open(os.path.expanduser('~/.secrets/awalp-wp.txt')) as f:
        for line in f:
            if '=' in line:
                k, v = line.strip().split('=', 1)
                cfg[k] = v
    return cfg

def api(cfg, path, params=''):
    sep = '&' if '?' in path else '?'
    url = cfg['WP_URL'] + '/wp-json/wp/v2' + path + sep + 'per_page=100' + (('&' + params) if params else '')
    auth = f"{cfg['WP_USER']}:{cfg['WP_APP_PASSWORD']}"
    r = subprocess.run(['curl', '-s', '-u', auth, url], capture_output=True, text=True)
    try:
        return json.loads(r.stdout)
    except json.JSONDecodeError:
        return {'_error': 'non-json', '_body': r.stdout[:500]}

def api_root(cfg):
    r = subprocess.run(['curl', '-s', cfg['WP_URL'] + '/wp-json/'], capture_output=True, text=True)
    return json.loads(r.stdout)

def h(n, s): return f"\n{'#'*n} {s}\n"
def row(cells): return '| ' + ' | '.join(str(c) for c in cells) + ' |'

def main():
    cfg = load_cfg()
    out = []
    out.append(f"# AWALP WordPress Site Audit\n")
    out.append(f"_Generated: {datetime.now().strftime('%Y-%m-%d %H:%M')} via WP REST API_\n")

    # Root info
    root = api_root(cfg)
    out.append(h(2, 'Site'))
    out.append(f"- **URL:** {root.get('url')}")
    out.append(f"- **Name:** {root.get('name')}")
    out.append(f"- **Description:** {root.get('description')}")
    out.append(f"- **Timezone:** {root.get('timezone_string')}")
    out.append(f"- **GMT offset:** {root.get('gmt_offset')}")
    out.append(f"- **Home:** {root.get('home')}")
    out.append(f"- **Authentication methods:** {', '.join(root.get('authentication', {}).keys()) or '(none listed)'}")
    ns = root.get('namespaces', [])
    out.append(f"- **API namespaces:** {len(ns)} — {', '.join(ns[:15])}{'...' if len(ns)>15 else ''}")

    # Plugins
    plugins = api(cfg, '/plugins')
    out.append(h(2, f"Plugins ({len(plugins) if isinstance(plugins, list) else '?'})"))
    if isinstance(plugins, list):
        active = [p for p in plugins if p.get('status') == 'active']
        inactive = [p for p in plugins if p.get('status') != 'active']
        out.append(f"\n**Active ({len(active)}):**\n")
        out.append(row(['Name', 'Version', 'Author', 'Description']))
        out.append(row(['---', '---', '---', '---']))
        for p in sorted(active, key=lambda x: x.get('name', '').lower()):
            desc = (p.get('description', {}).get('raw') or '')[:80].replace('|', '\\|').replace('\n', ' ')
            out.append(row([p.get('name'), p.get('version'), (p.get('author') or '').replace('|','\\|')[:40], desc]))
        if inactive:
            out.append(f"\n**Inactive ({len(inactive)}):**\n")
            out.append(row(['Name', 'Version', 'Author']))
            out.append(row(['---', '---', '---']))
            for p in sorted(inactive, key=lambda x: x.get('name', '').lower()):
                out.append(row([p.get('name'), p.get('version'), (p.get('author') or '')[:40]]))
    else:
        out.append(f"\n_Plugins endpoint error: {plugins}_")

    # Themes
    themes = api(cfg, '/themes')
    out.append(h(2, f"Themes ({len(themes) if isinstance(themes, list) else '?'})"))
    if isinstance(themes, list):
        out.append(row(['Stylesheet', 'Name', 'Version', 'Status', 'Parent']))
        out.append(row(['---', '---', '---', '---', '---']))
        for t in themes:
            name = t.get('name', {}).get('raw') or t.get('name')
            version = t.get('version')
            status = t.get('status')
            parent = t.get('template') if t.get('template') != t.get('stylesheet') else ''
            out.append(row([t.get('stylesheet'), name, version, status, parent]))

    # Users
    users = api(cfg, '/users', 'context=edit')
    out.append(h(2, f"Users ({len(users) if isinstance(users, list) else '?'})"))
    if isinstance(users, list):
        out.append(row(['ID', 'Username', 'Name', 'Email', 'Roles', 'Registered']))
        out.append(row(['---', '---', '---', '---', '---', '---']))
        for u in sorted(users, key=lambda x: x.get('id', 0)):
            out.append(row([u.get('id'), u.get('slug'), u.get('name'),
                            u.get('email', ''), ','.join(u.get('roles', [])),
                            (u.get('registered_date') or '')[:10]]))

    # Pages
    pages = api(cfg, '/pages', 'status=publish,draft,private&context=edit')
    out.append(h(2, f"Pages ({len(pages) if isinstance(pages, list) else '?'})"))
    if isinstance(pages, list):
        out.append(row(['ID', 'Slug', 'Title', 'Status', 'Template', 'Modified']))
        out.append(row(['---', '---', '---', '---', '---', '---']))
        for p in sorted(pages, key=lambda x: x.get('slug', '')):
            title = (p.get('title', {}).get('rendered') or '').replace('|', '\\|')
            out.append(row([p.get('id'), p.get('slug'), title[:50], p.get('status'),
                            p.get('template') or 'default', (p.get('modified') or '')[:10]]))

    # Posts (just count + recent)
    posts = api(cfg, '/posts', 'per_page=100')
    out.append(h(2, f"Posts ({len(posts) if isinstance(posts, list) else '?'})"))
    if isinstance(posts, list) and posts:
        out.append(row(['ID', 'Slug', 'Title', 'Status', 'Date']))
        out.append(row(['---', '---', '---', '---', '---']))
        for p in sorted(posts, key=lambda x: x.get('date', ''), reverse=True)[:20]:
            title = (p.get('title', {}).get('rendered') or '').replace('|', '\\|')
            out.append(row([p.get('id'), p.get('slug'), title[:50], p.get('status'), (p.get('date') or '')[:10]]))
        if len(posts) > 20: out.append(f"\n_Showing 20 most recent of {len(posts)}._")

    # Custom post types (detect via API index)
    types_url = cfg['WP_URL'] + '/wp-json/wp/v2/types'
    auth = f"{cfg['WP_USER']}:{cfg['WP_APP_PASSWORD']}"
    tr = subprocess.run(['curl', '-s', '-u', auth, types_url], capture_output=True, text=True)
    try:
        types = json.loads(tr.stdout)
    except json.JSONDecodeError:
        types = {}
    out.append(h(2, f"Post Types (custom content types, {len(types) if isinstance(types, dict) else '?'} total)"))
    if isinstance(types, dict):
        out.append(row(['Slug', 'Name', 'Hierarchical', 'REST Base']))
        out.append(row(['---', '---', '---', '---']))
        for slug, t in sorted(types.items()):
            name = t.get('name')
            out.append(row([slug, name, t.get('hierarchical', False), t.get('rest_base', '')]))

    # Menus
    menus = api(cfg, '/menus')
    if isinstance(menus, list):
        out.append(h(2, f"Navigation Menus ({len(menus)})"))
        if menus:
            out.append(row(['ID', 'Name', 'Slug', 'Locations']))
            out.append(row(['---', '---', '---', '---']))
            for m in menus:
                out.append(row([m.get('id'), m.get('name'), m.get('slug'),
                                ','.join(m.get('locations', []))]))

    # Media count (just count, no listing)
    media = api(cfg, '/media', 'per_page=1')
    media_hdr_url = cfg['WP_URL'] + '/wp-json/wp/v2/media?per_page=1'
    mr = subprocess.run(['curl', '-s', '-I', '-u', auth, media_hdr_url], capture_output=True, text=True)
    total_media = '?'
    for line in mr.stdout.splitlines():
        if line.lower().startswith('x-wp-total:'):
            total_media = line.split(':', 1)[1].strip()
    out.append(h(2, 'Media Library'))
    out.append(f"- **Total items:** {total_media}")

    # Write output
    out_path = '/Users/Ben/engineering_projects/awalp-site/awalp-site-audit.md'
    with open(out_path, 'w') as f:
        f.write('\n'.join(out) + '\n')
    print(f"Wrote: {out_path}")

if __name__ == '__main__':
    main()
