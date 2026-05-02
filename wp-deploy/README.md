# AWALP Map — WordPress Deployment

Files for embedding the well map into **awalp.org/map-of-wells/** via a `[awalp_map]` shortcode registered in the Salient child theme.

## Files in this folder

| File | Purpose | Destination |
|---|---|---|
| `functions.php` | Complete child-theme `functions.php` — salient-child boilerplate + AWALP shortcode + CSS | Replaces `wp-content/themes/salient-child/functions.php` wholesale |
| `wells-data.js` | Well data (regenerated from CSVs) | Uploaded to `salient-child/assets/` |
| `map-init.js` | Leaflet initialization | Uploaded to `salient-child/assets/` |
| `update-page.py` | REST API script that sets the Map of Wells page content to `[awalp_map]`; supports `--dry-run` and `--restore` | Run locally |
| `page-506-backup.txt` | Backup of original page content (created by `update-page.py` on first deploy) | Local only, used for rollback |

## Access & prerequisites

- **WP REST API credentials** at `~/.secrets/awalp-wp.txt` (admin Application Password, scoped per-user, revocable from wp-admin → Users → Profile)
- **WP File Manager** plugin installed (already active on awalp.org) — used to upload/overwrite JS files in the child theme folder
- **UpdraftPlus** plugin installed — take a backup before any change
- No SFTP / Cloudways hosting login required (none needed — all changes go through wp-admin)

## What can / can't be automated

| Action | Automatable via REST API? | How |
|---|---|---|
| Edit page content (`/map-of-wells/`) | ✅ Yes | `python3 wp-deploy/update-page.py` |
| Install / activate plugins | ✅ Yes | `POST /wp/v2/plugins` |
| Read site inventory | ✅ Yes | `python3 wp-audit.py` (in repo root) |
| Upload JS to theme folder (`wells-data.js`, `map-init.js`) | ❌ No | Drag-drop via **wp-admin → WP File Manager** → `salient-child/assets/` |
| Edit `functions.php` | ❌ No | Paste via **wp-admin → Appearance → Theme File Editor** |

Theme-file edits and uploads must be done manually because the WordPress REST API doesn't expose theme file paths.

## Initial deployment (only runs once)

1. **Backup** via UpdraftPlus → Backup Now (Files + Database). Wait for green checkmarks.
2. **Upload 2 JS files** via WP File Manager to `wp-content/themes/salient-child/assets/`:
   - `wells-data.js`
   - `map-init.js`
3. **Replace `functions.php`**: Appearance → Theme File Editor → Salient Child Theme → functions.php → Cmd+A, delete, paste the full contents of `wp-deploy/functions.php` → Update File.
4. **Update page content**:
   ```bash
   python3 wp-deploy/update-page.py --dry-run   # preview
   python3 wp-deploy/update-page.py             # do it
   ```
5. **Purge caches**: Top wp-admin bar → Breeze → Purge All Cache, then Object Cache Pro → Flush Cache (if visible).
6. **Verify** at https://awalp.org/map-of-wells/ in incognito.

## Ongoing updates

### Data refresh (new CSV export from Google Sheet)

```bash
# 1. Replace CSVs in repo root
# 2. Regenerate the JS
python3 generate-data.py
# 3. Copy to deploy folder
cp wells-data.js wp-deploy/wells-data.js
# 4. In wp-admin: WP File Manager → salient-child/assets/ → drag new wells-data.js (overwrite prompt → Yes)
# 5. Purge Breeze cache
```

### Code/style tweaks (`functions.php`)

1. Edit `wp-deploy/functions.php` locally.
2. Appearance → Theme File Editor → functions.php → Cmd+A, delete, paste, Update File.
3. Purge Breeze cache.
4. On mobile: test with a cache-buster URL like `?v=N` since mobile caches can lag.

### Map JS (`map-init.js`)

Edit `wp-deploy/map-init.js` → re-upload via WP File Manager → purge Breeze cache. The filemtime-based cache-buster in `awalp_register_map_assets()` handles browser cache.

## Cache layers (important for debugging "my change isn't showing")

1. **Breeze** (Cloudways page cache) — separate caches per mobile/desktop user agent. Purge All Cache covers both.
2. **Object Cache Pro** — Redis cache for DB queries.
3. **Browser cache** — CDN-level `Cache-Control: max-age=2592000` on JS files. The filemtime cache-buster invalidates on upload.
4. **Mobile Safari** especially aggressive; hit `?v=anything-new` to force fresh.

## Rollback

| Problem | Recovery |
|---|---|
| Page content broken | `python3 wp-deploy/update-page.py --restore` |
| `functions.php` broke the site | wp-admin should still load (WP validates PHP before saving). If so: Theme File Editor → remove the pasted AWALP block or paste prior `functions.php` |
| Totally broken | UpdraftPlus → Existing Backups → Restore. Worst case, Cloudways support has host-level backups |

## Key architectural choices

- **Inline CSS in shortcode output** (not a separate stylesheet) — scopes CSS to only pages using `[awalp_map]`, zero effect on other pages.
- **Scoped class prefix `awalp-`** on all custom classes + `#awalp-map` element ID — no collision with Salient/WPBakery.
- **`has_shortcode()` guard** — Leaflet CSS/JS only enqueued on pages that actually render the shortcode.
- **Viewport breakout** (`width: 100vw; left: 50%; margin-left: -50vw` on `.awalp-map-wrapper`) — escapes Salient's `.container.main-content` max-width: 420px constraint so the map spans the full viewport on any device. Only affects this page since `.awalp-map-wrapper` only exists inside the shortcode.
- **Search overlay on the map**, not above it — `.awalp-search-control` is absolutely positioned inside `.awalp-map-frame` (the positioning context wrapping `#awalp-map`), anchored top-left with `left: 50px` to clear Leaflet's +/- zoom buttons. `L.DomEvent.disableClickPropagation` + `disableScrollPropagation` keep typing/scrolling inside the input from panning the map.
- **No Leaflet popups** — well details render in a side drawer (`.awalp-well-drawer`). Desktop: absolute right edge of `.awalp-map-frame`, full map height. Mobile (`max-width: 700px`): `position: fixed` to viewport bottom, capped at 40vh, content scrolls inside.
- **Drawer state machine** — `data-state` on `#awalp-well-drawer` is one of `hidden` / `expanded` / `collapsed`. Drawer body uses `transform: translateX/Y` for slide animation; collapsed state shows a peek tab (desktop right edge / mobile bottom bar) with chevron + small × to fully deselect.
- **Selected well visual** — clicked or selected well swaps its marker icon to violet (`#7c3aed`) via `.awalp-well-marker-selected`, with a soft glow `drop-shadow`. Reverts when deselected or another well is selected.
- **Recenter is opt-in** — `selectWell(key, { recenter: true })` flies the map to the well; map-marker clicks pass `recenter: false` so the map stays put. Search-result clicks pass `true`.
- **Salient button overrides** — Salient styles `<button>` aggressively. Drawer's close (×), peek expand, and peek deselect buttons get an `!important` reset block in the inline CSS to neutralize background/border/font/box-shadow/text-transform/letter-spacing/text-shadow.
