# AGENTS.md

Orientation for AI agents (Claude Code, Cursor, Codex, Aider, etc.) working in this repo.

## What this repo is

An interactive Leaflet map of AWALP's wells, deployed in two places:

- **Local / staging preview**: `index.html` at the repo root (single-file vanilla HTML/CSS/JS, also served at https://bencappello.com/awalp-site/ via GitHub Pages)
- **Production**: embedded into https://awalp.org/map-of-wells/ via a `[awalp_map]` shortcode registered in the Salient WordPress child theme. Files in `wp-deploy/` mirror the staging behavior with `awalp-` namespaced classes/IDs.

No backend, no build step. `generate-data.py` is the only compile step (CSV → `wells-data.js`), run manually when data changes.

For the deep-dive on architecture, file responsibilities, and how the two-deploy model works, read `ARCHITECTURE.md`.

## Repo layout

```
awalp-site/
├── index.html                 # staging single-file app
├── wells-data.js              # well data (auto-generated from CSVs)
├── generate-data.py           # CSV → wells-data.js compiler
├── ARCHITECTURE.md            # full architectural reference
├── wp-deploy/                 # files mirrored to the awalp.org child theme
│   ├── functions.php          # shortcode + scoped CSS + asset enqueues
│   ├── map-init.js            # Leaflet init scoped to #awalp-map / .awalp-*
│   ├── wells-data.js          # mirror of repo root
│   ├── update-page.py         # REST API script for /map-of-wells/ page content
│   ├── page-506-backup.txt    # rollback content
│   └── README.md              # deployment + rollback playbook
└── docs/solutions/            # documented solutions to past problems
                               # (bugs, design patterns, conventions),
                               # organized by category with YAML frontmatter
                               # (module, tags, problem_type, applies_when).
                               # Relevant when implementing or debugging in
                               # a documented area; grep titles/tags before
                               # starting work that touches the same surface.
```

## Working conventions

- **Two deploy targets, two namespaces**: the staging `index.html` uses generic class names (`.well-drawer`, `.map-wrapper`, `#well-search`); the WP version uses the `awalp-` prefix (`.awalp-well-drawer`, `.awalp-map-wrapper`, `#awalp-well-search`) to avoid collisions with the Salient theme. UI changes typically land in `index.html` first, get verified locally, then mirror to `wp-deploy/` as a separate step.
- **No build step**: edit, refresh, verify. Vanilla Leaflet + vanilla JS. Don't introduce npm, bundlers, or transpilers without strong reason.
- **WordPress deploys are manual**: see `wp-deploy/README.md`. The `functions.php` goes through the WP Theme File Editor (paste the whole file); JS files go through WP File Manager.
- **Cache layers on production**: Breeze (Cloudways page cache) and Object Cache Pro (Redis) both need purging after a `functions.php` or `map-init.js` update. Mobile Safari caches are aggressive; a `?v=N` URL bust helps when verifying.

## Verifying changes

For UI changes, start a local server and check the behavior in a browser. Do not rely solely on visual code review:

```bash
python3 -m http.server 8765
# open http://localhost:8765 in a browser, or use Playwright MCP
```

Walk through the golden path (search → select → drawer opens) and the edge cases (collapse → peek tab → expand; deselect; mobile viewport at 390x844; direct marker click does not zoom).

## Documented learnings

`docs/solutions/` is the project's institutional memory for non-obvious problems and reusable patterns. Each file has YAML frontmatter (`title`, `module`, `problem_type`, `component`, `tags`, `applies_when`). When starting a task that touches an area where a learning might exist (UI patterns, CSS gotchas, WordPress deploy traps), grep the folder first:

```bash
grep -r "drawer\|mobile" docs/solutions/ --include="*.md" -l
```

When solving a non-trivial problem, capture the learning by running `/ce-compound` (compound-engineering plugin). Future sessions benefit from the documented context.
