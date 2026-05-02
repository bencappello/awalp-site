# AWALP Well Map — Architecture & Data Guide

## Overview

An interactive Leaflet map of AWALP's wells, deployed in two places:

1. **Local / staging preview** — `index.html` at the repo root, also served at https://bencappello.com/awalp-site/ via GitHub Pages. Used for fast iteration before shipping.
2. **Production** — embedded into https://awalp.org/map-of-wells/ via a `[awalp_map]` shortcode registered in the Salient child theme. Shares the same `wells-data.js` data file.

No backend and no build step. `generate-data.py` is the only compile step (CSV → `wells-data.js`), run manually when data changes.

## File Structure

```
awalp-site/
├── index.html                          # Local/staging map UI (HTML/CSS/JS, ~9KB)
├── wells-data.js                       # Well data as JS arrays (~43KB, auto-generated)
├── generate-data.py                    # Script that parses CSVs → wells-data.js
├── Well Database 2025-03-06.xlsx - New Wells.csv       # Source data
├── Well Database 2025-03-06.xlsx - Repaired Wells.csv  # Source data
├── wp-audit.py                         # Dumps the awalp.org plugin/theme/page inventory via WP REST API
├── awalp-site-audit.md                 # Output of wp-audit.py — current as of Apr 2026
├── wp-deploy/                          # Files that go into the awalp.org child theme
│   ├── functions.php                   # Full salient-child functions.php (shortcode + scoped CSS + enqueues)
│   ├── wells-data.js                   # Copy of the data file (mirrors repo root)
│   ├── map-init.js                     # Leaflet init, scoped to #awalp-map + .awalp-* classes
│   ├── update-page.py                  # REST API script: updates /map-of-wells/ page content
│   ├── page-506-backup.txt             # Pre-deploy page content (for rollback)
│   └── README.md                       # Deployment + update + rollback playbook
└── ARCHITECTURE.md                     # This file
```

## How It Works

### Two-file architecture

The prototype is split into two files instead of one to avoid output size issues:

- **`wells-data.js`** — Two JS arrays (`NEW_WELLS` and `REPAIRED_WELLS`) with pre-parsed decimal coordinates. Loaded via `<script src="wells-data.js">`, which works with `file://` protocol (unlike `fetch()`, which would fail due to CORS).
- **`index.html`** — Leaflet map, styles, popup logic, and layer toggle controls. References `wells-data.js` via a script tag.

### Libraries (CDN, no API keys)

- **Leaflet.js v1.9.4** — Map rendering with OpenStreetMap tiles
- **Google Fonts (Inter)** — Typography

### Map features

- **Blue circle markers** (`#2563EB`) for new wells
- **Green circle markers** (`#16A34A`) for repaired wells
- **Inactive/failed wells** appear dimmed (opacity 0.4, dashed stroke, gray fill) — currently only 1 inactive well has coordinates (N22-10 Buturage)
- **Click popup** shows: village name, well #, active status, people served, district/region, install/repair date, pump type, depth, dedication info, comments
- **Checkboxes** above the map toggle each layer on/off
- **Centered** on Kagera region, Tanzania (~-1.5°S, 31.5°E), zoom level 8

### Stats (hardcoded in HTML)

- 84 New Wells / 83 Repaired Wells / 415K+ People Served
- These come from the summary rows at the top of each CSV

---

## Data Pipeline

### Source CSVs

Both CSVs are exports from an Excel workbook. They have:
- Summary rows at the top (totals, counts)
- A header row (row 3 for new wells, row 4 for repaired)
- Data rows interspersed with blank rows and section headers ("Wells Developed 2023", etc.)

### `generate-data.py` — How data is parsed

Run with `python3 generate-data.py` from the project directory. It:

1. **Reads both CSVs** using Python's `csv.reader`
2. **Filters rows**: skips blanks, section headers, and summary rows
   - New wells: includes all rows where Well # starts with `N` (both active and inactive)
   - Repaired wells: includes only rows where `Active?` = `YES` (skips `PRIOR` entries, which are historical re-repairs of the same well)
3. **Parses DMS coordinates** to decimal degrees (see below)
4. **Writes `wells-data.js`** with compact JSON arrays

### Coordinate parsing

The CSVs contain DMS (degrees/minutes/seconds) coordinates in many inconsistent formats. The `parse_coord()` function handles all observed variants:

| Format | Example | Explanation |
|--------|---------|-------------|
| Standard | `1° 31' 12.69" S` | Normal DMS with degree symbol |
| Compact | `1°37' 17.35" S` | No space after degree symbol |
| No spaces | `1°35'31.1" S` | Fully compact |
| Dot artifact | `31°.23'15.59" E` | Stray `.` after `°` — stripped as noise |
| Space before `°` | `1 °35'1.16" S` | Space before degree symbol |
| Curly quotes | `00°20'3.75\u201dN` | U+2019 (`'`) and U+201D (`"`) instead of straight quotes |
| Unicode primes | `1\u02b9 37' 36.26\u02baS` | U+02B9 (`ʹ`) and U+02BA (`ʺ`) modifier primes |
| `0` replaces `°` | `1037'36.26"S` | Digit zero where `°` should be (common in repaired CSV) |
| `0`+space replaces `°` | `10 35'57.7" S` | Same, with a space after the `0` |
| Double single-quotes | `1° 14' 36.44'' S` | `''` used as seconds marker |
| Comma decimal | `1°40'48,2"S` | European-style comma for decimal point |
| Leading zero degrees | `00°20'3.75"N` | Uganda well at 0° latitude |

**Key insight for the `0`-replaces-`°` pattern:** When no `°` is present but a minutes marker (`'`) exists, the parser infers degree boundaries by position:
- Latitude (N/S): first 1 digit is degrees (values 0–3 in this region)
- Longitude (E/W): first 2 digits are degrees (values 30–33 in this region)
- The `0` after degrees is the corrupted `°` symbol and is stripped

**Validation:** After parsing, coordinates are checked against East Africa bounds (lat: -5 to 2, lon: 28 to 36). Minutes/seconds must be < 60. Wells failing validation are silently skipped.

### Data fields in `wells-data.js`

Short property names are used to reduce file size:

| Key | Meaning | Source column (new) | Source column (repaired) |
|-----|---------|--------------------|-----------------------|
| `w` | Well number | col 0 | col 0 |
| `v` | Village name | col 1 | col 1 |
| `a` | Active (boolean) | col 2 = "YES" | always true (filtered) |
| `s` | People served (int) | col 4 | col 5 |
| `lt` | Latitude (decimal, null if unparseable) | col 5 | col 6 |
| `ln` | Longitude (decimal, null if unparseable) | col 6 | col 7 |
| `di` | District | col 7 | col 8 |
| `re` | Region | col 8 | col 9 |
| `dt` | Date (US format string) | col 10 | col 11 |
| `pt` | Pump type | col 12 | col 14 (fallback col 12) |
| `dp` | Depth (formatted string) | cols 13+14 | col 15 |
| `dTo` | Dedicated to | col 27 | col 19 |
| `dBy` | Dedicated by | col 28 | col 20 |
| `c` | Comments | col 29 | col 29 |
| `rd` | Repair description (repaired only) | — | col 16 |

### Current data coverage (as of March 2025)

- **New wells:** 96 total in CSV → 84 active, 12 inactive. 73 have valid coordinates (on map).
- **Repaired wells:** 83 active entries in CSV (PRIOR entries filtered out). 61 have valid coordinates (on map).
- **134 total markers** on the map.
- **Zero parse failures** — every well with coordinate data in the CSV was successfully parsed. All 45 missing wells have `?` or blank coordinates in the source data.

---

## Updating the Data

When new CSV exports are available:

1. Replace the CSV files in the project directory
2. Run `python3 generate-data.py`
3. Verify the output counts look reasonable
4. Refresh `index.html` in the browser to spot-check local version
5. Copy the regenerated `wells-data.js` into `wp-deploy/wells-data.js` and upload to WordPress (see `wp-deploy/README.md`)

If the aggregate stats change (new/repaired counts, people served), update the hardcoded values in two places:
- Local: the `.stats` section of `index.html`
- Production: the stats row inside `awalp_map_shortcode()` in `wp-deploy/functions.php`

**Aggregate stat caveat:** the hero numbers currently show "90+ / 105+ / 340K+" to match the numbers on awalp.org. These were set manually to mirror the live site, not computed from the data. The CSV's own summary rows say 84 active new / 83 active repaired / 415K+ people served, but 415K double-counts 16 villages that appear in both New and Repaired files. The 340K on the live site is (likely) deduplicated. Neither our page nor the rest of the site counts the 4+ Kenyan wells (partner projects not in our CSV).

## Production deployment (awalp.org)

The map lives at https://awalp.org/map-of-wells/ via the `[awalp_map]` shortcode. The complete deployment + update + rollback playbook is in `wp-deploy/README.md`. High-level:

- **Page content** (the shortcode placement) is edited via WP REST API (`update-page.py`).
- **Theme files** (`functions.php`, `wells-data.js`, `map-init.js`) are uploaded manually via the WP File Manager plugin in wp-admin — the REST API doesn't expose theme file paths.
- **Caches** (Breeze + Object Cache Pro) must be purged after any change. Mobile caches lag; use a cache-buster query string to verify.

REST API credentials live at `~/.secrets/awalp-wp.txt` (admin Application Password; revocable from wp-admin → Users → Profile).

## Design Decisions

- **Two deployment targets, one data file**: `wells-data.js` is shared between the local `index.html` preview and the WordPress shortcode. Regenerating once updates both.
- **Static site + shortcode embed, not a WP plugin**: The production deployment is a shortcode in the child theme's `functions.php`, not a custom plugin. Reason: the only two places that need Leaflet + data are this one page and our local preview — a plugin would be over-engineering, and the shortcode lives comfortably alongside the existing `salient_child_enqueue_styles()` function.
- **Scoped CSS prefix (`awalp-`) + `#awalp-map` element**: All custom classes prefixed so nothing collides with Salient or WPBakery. Also isolates our styles to pages with the shortcode only.
- **Viewport breakout on the wrapper**: Salient caps `.container.main-content` at ~420px on this page. `.awalp-map-wrapper` uses `width: 100vw; left: 50%; margin-left: -50vw` to span the full viewport regardless of Salient's container. Only affects pages that render the shortcode.
- **Pre-parsed coordinates**: The Python script converts DMS → decimal at build time rather than at runtime. Keeps the JS simple and avoids shipping a DMS parser to the browser.
- **PRIOR repairs filtered**: The repaired CSV has multiple entries per well (one per repair event). Only the `Active? = YES` entry is shown to avoid duplicate markers. Count of 83 matches the CSV's own "Total # Active Wells" summary.
- **Short property names**: The JS data uses abbreviated keys (`w`, `v`, `lt`, etc.) to keep `wells-data.js` compact (~43KB vs ~65KB+ with full names).
