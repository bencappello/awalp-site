#!/usr/bin/env python3
"""Update the /map-of-wells/ page content to use the [awalp_map] shortcode.

Reads credentials from ~/.secrets/awalp-wp.txt.
Usage:
  python3 update-page.py               # real run
  python3 update-page.py --dry-run     # show diff, make no changes
  python3 update-page.py --restore     # restore previous content from backup file
"""
import subprocess, json, os, sys, difflib
from pathlib import Path

PAGE_ID = 506  # Map of Wells
BACKUP_FILE = Path(__file__).parent / 'page-506-backup.txt'

NEW_CONTENT = '[vc_row full_width="stretch_row_content_no_spaces" column_margin="none" top_padding="0" bottom_padding="0"][vc_column column_padding="no-extra-padding" column_padding_position="all" background_color_opacity="1" column_shadow="none" column_border_radius="none" width="1/1" column_border_width="none" column_border_style="solid"][vc_column_text][awalp_map][/vc_column_text][/vc_column][/vc_row]'


def load_cfg():
    cfg = {}
    with open(os.path.expanduser('~/.secrets/awalp-wp.txt')) as f:
        for line in f:
            if '=' in line:
                k, v = line.strip().split('=', 1)
                cfg[k] = v
    return cfg


def curl(cfg, method, path, body=None):
    auth = f"{cfg['WP_USER']}:{cfg['WP_APP_PASSWORD']}"
    url = cfg['WP_URL'] + '/wp-json/wp/v2' + path
    args = ['curl', '-s', '-w', '\nHTTP_STATUS:%{http_code}', '-u', auth,
            '-X', method, '-H', 'Content-Type: application/json', url]
    if body is not None:
        args.extend(['-d', json.dumps(body)])
    r = subprocess.run(args, capture_output=True, text=True)
    stdout, _, status = r.stdout.rpartition('\nHTTP_STATUS:')
    try:
        return int(status.strip()), json.loads(stdout)
    except json.JSONDecodeError:
        return int(status.strip()) if status.strip().isdigit() else 0, {'_raw': stdout[:500]}


def get_current_content(cfg):
    code, data = curl(cfg, 'GET', f'/pages/{PAGE_ID}?context=edit')
    if code != 200:
        print(f"Failed to read page {PAGE_ID}: HTTP {code}")
        print(data)
        sys.exit(1)
    return data.get('content', {}).get('raw', '')


def restore(cfg):
    if not BACKUP_FILE.exists():
        print(f"No backup file at {BACKUP_FILE} — nothing to restore.")
        sys.exit(1)
    content = BACKUP_FILE.read_text()
    print(f"Restoring page {PAGE_ID} from {BACKUP_FILE} ({len(content)} chars)...")
    code, data = curl(cfg, 'POST', f'/pages/{PAGE_ID}', {'content': content})
    if code in (200, 201):
        print(f"OK — page restored. Modified: {data.get('modified')}")
    else:
        print(f"FAILED — HTTP {code}")
        print(data)
        sys.exit(1)


def main():
    cfg = load_cfg()
    args = sys.argv[1:]

    if '--restore' in args:
        restore(cfg)
        return

    current = get_current_content(cfg)
    print(f"Current content for page {PAGE_ID} ({len(current)} chars):")
    print('-' * 60)
    print(current[:400] + ('...' if len(current) > 400 else ''))
    print('-' * 60)
    print()
    print(f"Proposed new content ({len(NEW_CONTENT)} chars):")
    print('-' * 60)
    print(NEW_CONTENT)
    print('-' * 60)

    if '--dry-run' in args:
        print("\n[DRY RUN] No changes made. Re-run without --dry-run to apply.")
        return

    # Save backup
    BACKUP_FILE.write_text(current)
    print(f"\nBackup saved to: {BACKUP_FILE}")
    print(f"(to rollback: python3 update-page.py --restore)")

    # Update
    print(f"\nUpdating page {PAGE_ID}...")
    code, data = curl(cfg, 'POST', f'/pages/{PAGE_ID}', {'content': NEW_CONTENT})
    if code in (200, 201):
        print(f"OK — HTTP {code}, modified {data.get('modified')}")
        print(f"Live URL: {data.get('link')}")
        print("\nRemember to purge caches: wp-admin top bar → Breeze → Purge All Cache,")
        print("then → Object Cache Pro → Flush (if present).")
    else:
        print(f"FAILED — HTTP {code}")
        print(data)
        sys.exit(1)


if __name__ == '__main__':
    main()
