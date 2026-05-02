<?php

add_action( 'wp_enqueue_scripts', 'salient_child_enqueue_styles', 100);

function salient_child_enqueue_styles() {

        $nectar_theme_version = nectar_get_theme_version();
        wp_enqueue_style( 'salient-child-style', get_stylesheet_directory_uri() . '/style.css', '', $nectar_theme_version );

    if ( is_rtl() ) {
           wp_enqueue_style(  'salient-rtl',  get_template_directory_uri(). '/rtl.css', array(), '1', 'screen' );
        }
}



/**
 * ====================================================================
 * AWALP Well Map Shortcode
 * ====================================================================
 * Registers [awalp_map] to display the interactive well map.
 *
 * Required companion files in this child theme:
 *   salient-child/assets/wells-data.js   (well data, regenerated from CSV)
 *   salient-child/assets/map-init.js     (Leaflet initialization)
 *
 * To update data: replace wells-data.js via WP File Manager.
 * To update behavior: edit map-init.js, re-upload, purge caches.
 *
 * Leaflet CSS/JS loaded from unpkg CDN. No local copy needed.
 * ====================================================================
 */

// Enqueue assets only on pages that actually use the shortcode.
function awalp_register_map_assets() {
    if ( ! is_singular() ) return;
    $post = get_post();
    if ( ! $post || ! has_shortcode( $post->post_content, 'awalp_map' ) ) return;

    wp_enqueue_style(
        'awalp-leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
        array(),
        '1.9.4'
    );
    wp_enqueue_script(
        'awalp-leaflet',
        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
        array(),
        '1.9.4',
        true
    );

    $data_path = get_stylesheet_directory() . '/assets/wells-data.js';
    $init_path = get_stylesheet_directory() . '/assets/map-init.js';

    wp_enqueue_script(
        'awalp-wells-data',
        get_stylesheet_directory_uri() . '/assets/wells-data.js',
        array( 'awalp-leaflet' ),
        file_exists( $data_path ) ? filemtime( $data_path ) : '1',
        true
    );
    wp_enqueue_script(
        'awalp-map-init',
        get_stylesheet_directory_uri() . '/assets/map-init.js',
        array( 'awalp-wells-data' ),
        file_exists( $init_path ) ? filemtime( $init_path ) : '1',
        true
    );
}
add_action( 'wp_enqueue_scripts', 'awalp_register_map_assets' );

// Shortcode output — stats + map (with overlaid search + side drawer) + legend.
function awalp_map_shortcode( $atts ) {
    $droplet = function( $color ) {
        return '<svg viewBox="0 0 24 32" width="12" height="16" aria-hidden="true" style="vertical-align:middle;">
            <path d="M 12 2 C 6 10 3 15 3 20 C 3 25 7 30 12 30 C 17 30 21 25 21 20 C 21 15 18 10 12 2 Z" fill="' . esc_attr( $color ) . '" stroke="#ffffff" stroke-width="1.2"/></svg>';
    };

    ob_start();
    ?>
    <style>
        /* Break out of Salient's narrow .container.main-content (hard-caps content at ~420px on this page) */
        .awalp-map-wrapper {
            font-family: 'Roboto', system-ui, sans-serif;
            color: #32373c;
            width: 100vw;
            position: relative;
            left: 50%;
            margin-left: -50vw;
            max-width: 100vw;
        }
        .awalp-map-wrapper *, .awalp-map-wrapper *::before, .awalp-map-wrapper *::after { box-sizing: border-box; }
        .awalp-stats-section { background: #fff; padding: 40px calc(100vw * 0.05) 24px; text-align: center; }
        .awalp-stats { display: flex; justify-content: center; gap: 24px; flex-wrap: wrap; margin: 0; }
        .awalp-stat { background: #fff; padding: 18px 28px; min-width: 160px; text-align: center; border-bottom: 1px solid #2ac4ea; }
        .awalp-stat-num { font-family: 'objektiv-mk1', 'Roboto', system-ui, sans-serif; font-size: 1.75rem; font-weight: 700; color: #2556a7; line-height: 1.1; }
        .awalp-stat-label { font-size: 0.82rem; color: #64748b; margin-top: 4px; text-transform: uppercase; letter-spacing: 0.5px; }
        .awalp-map-section { max-width: 1200px; margin: 0 auto; padding: 28px 24px 40px; }
        .awalp-map-controls { display: flex; align-items: center; gap: 24px; margin-bottom: 12px; flex-wrap: wrap; }
        .awalp-map-controls label { display: flex; align-items: center; gap: 6px; font-size: 0.92rem; font-weight: 500; cursor: pointer; user-select: none; }
        .awalp-map-controls input[type="checkbox"] { width: 18px; height: 18px; accent-color: #2556a7; cursor: pointer; }
        .awalp-map-frame { position: relative; }
        #awalp-map { width: 100%; height: 550px; border-radius: 10px; border: 1px solid #e2e8f0; z-index: 0; }
        .awalp-legend { display: flex; gap: 20px; margin-top: 12px; font-size: 0.85rem; color: #64748b; flex-wrap: wrap; }
        .awalp-legend-item { display: flex; align-items: center; gap: 6px; }
        .awalp-legend-item svg { display: block; }

        /* Search control overlaid on the map, just right of the +/- zoom buttons */
        .awalp-search-control { position: absolute; top: 10px; left: 50px; z-index: 1000; width: 280px; max-width: calc(100% - 60px); }
        .awalp-search-input-wrapper { position: relative; box-shadow: 0 2px 8px rgba(0,0,0,0.12); border-radius: 8px; background: #fff; }
        .awalp-search-icon { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; pointer-events: none; }
        .awalp-map-wrapper #awalp-well-search {
            width: 100% !important; padding: 10px 36px 10px 38px !important;
            font-size: 0.92rem !important; font-family: 'Roboto', system-ui, sans-serif !important;
            border: 1px solid #cbd5e1 !important; border-radius: 8px !important;
            background: #fff !important; color: #32373c !important; box-shadow: none !important;
            line-height: 1.5 !important; height: auto !important;
            transition: border-color 0.15s, box-shadow 0.15s !important;
        }
        .awalp-map-wrapper #awalp-well-search:focus {
            outline: none !important; border-color: #2556a7 !important;
            box-shadow: 0 0 0 3px rgba(37, 86, 167, 0.15) !important;
        }
        .awalp-map-wrapper .awalp-search-clear {
            position: absolute !important; right: 6px !important; top: 50% !important;
            transform: translateY(-50%) !important; background: none !important; border: none !important;
            font-size: 1.5rem !important; line-height: 1 !important; color: #94a3b8 !important;
            cursor: pointer !important; padding: 2px 10px !important; border-radius: 4px !important;
            box-shadow: none !important; text-transform: none !important; letter-spacing: 0 !important;
            font-weight: normal !important; text-shadow: none !important;
            height: auto !important; min-height: 0 !important; width: auto !important; min-width: 0 !important;
            display: none;
        }
        .awalp-map-wrapper .awalp-search-clear:hover { background: #f1f5f9 !important; color: #475569 !important; }
        .awalp-search-clear.awalp-visible { display: block !important; }

        /* Search results popover — animated, focus-driven */
        .awalp-search-results { margin-top: 6px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; box-shadow: 0 6px 16px rgba(0,0,0,0.10); max-height: 0; overflow: hidden; opacity: 0; transform: translateY(-4px); transition: max-height 180ms ease-out, opacity 180ms ease-out, transform 180ms ease-out; pointer-events: none; }
        .awalp-search-results[data-open="true"] { max-height: 320px; overflow-y: auto; opacity: 1; transform: translateY(0); pointer-events: auto; }
        .awalp-search-result { padding: 10px 14px; cursor: pointer; border-bottom: 1px solid #f1f5f9; transition: background 0.1s; display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: center; }
        .awalp-search-result:last-child { border-bottom: none; }
        .awalp-search-result:hover { background: #f8fafc; }
        .awalp-search-result.awalp-selected { background: #f5f3ff; box-shadow: inset 3px 0 0 #7c3aed; }
        .awalp-search-result-name { font-weight: 600; color: #2556a7; font-size: 0.95rem; }
        .awalp-search-result-meta { font-size: 0.8rem; color: #64748b; margin-top: 2px; }
        .awalp-search-result-badge { font-size: 0.68rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #2556a7; background: #eff6ff; padding: 3px 9px; border-radius: 12px; white-space: nowrap; }
        .awalp-search-result.awalp-no-location { cursor: default; opacity: 0.65; }
        .awalp-search-result.awalp-no-location .awalp-search-result-badge { background: #f1f5f9; color: #64748b; }
        .awalp-search-no-results { padding: 16px; text-align: center; color: #94a3b8; font-size: 0.88rem; }

        /* Map markers */
        .awalp-well-marker { transition: opacity 0.15s, filter 0.15s; }
        .awalp-well-marker svg { display: block; filter: drop-shadow(0 2px 4px rgba(0,0,0,0.25)); }
        .awalp-well-marker-inactive { opacity: 0.4; }
        .awalp-well-marker-inactive svg { filter: grayscale(100%) drop-shadow(0 1px 2px rgba(0,0,0,0.15)); }
        .awalp-well-marker-selected svg { filter: drop-shadow(0 0 6px rgba(124, 58, 237, 0.55)) drop-shadow(0 2px 4px rgba(0,0,0,0.3)); }
        .leaflet-div-icon { background: transparent; border: none; }

        /* Drawer (replaces popups) */
        .awalp-well-drawer { position: absolute; top: 0; right: 0; bottom: 0; width: 360px; max-width: calc(100% - 20px); z-index: 1001; pointer-events: none; overflow: hidden; }
        .awalp-well-drawer[data-state="hidden"] { display: none; }
        .awalp-drawer-body { position: absolute; inset: 0; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px 0 0 10px; box-shadow: -6px 0 20px rgba(15, 23, 42, 0.10); display: flex; flex-direction: column; transform: translateX(0); transition: transform 240ms ease-out; pointer-events: auto; overflow: hidden; }
        .awalp-well-drawer[data-state="collapsed"] .awalp-drawer-body { transform: translateX(calc(100% + 8px)); pointer-events: none; }
        .awalp-drawer-header { display: flex; align-items: flex-start; gap: 10px; padding: 16px 16px 12px; border-bottom: 1px solid #f1f5f9; }
        .awalp-drawer-title-block { flex: 1; min-width: 0; }
        .awalp-drawer-title { font-family: 'objektiv-mk1', 'Roboto', system-ui, sans-serif !important; font-size: 1.1rem !important; font-weight: 700 !important; color: #2556a7 !important; line-height: 1.3 !important; word-break: break-word; margin: 0 !important; }
        .awalp-drawer-subtitle { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 6px; font-size: 0.82rem; color: #64748b; }
        .awalp-drawer-badge { display: inline-block; font-size: 0.68rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; padding: 3px 9px; border-radius: 12px; white-space: nowrap; }
        .awalp-drawer-badge-active { background: #dcfce7; color: #166534; }
        .awalp-drawer-badge-inactive { background: #fee2e2; color: #991b1b; }
        .awalp-map-wrapper .awalp-drawer-close,
        .awalp-map-wrapper .awalp-drawer-peek-expand,
        .awalp-map-wrapper .awalp-drawer-peek-deselect {
            background: none !important; border: none !important; cursor: pointer !important;
            box-shadow: none !important; text-transform: none !important; letter-spacing: 0 !important;
            font-weight: 500 !important; text-shadow: none !important;
            min-height: 0 !important; min-width: 0 !important;
        }
        .awalp-map-wrapper .awalp-drawer-close { flex-shrink: 0; font-size: 1.6rem !important; line-height: 1 !important; color: #94a3b8 !important; padding: 0 6px !important; border-radius: 4px !important; height: auto !important; width: auto !important; }
        .awalp-map-wrapper .awalp-drawer-close:hover { background: #f1f5f9 !important; color: #475569 !important; }
        .awalp-drawer-content { flex: 1; overflow-y: auto; padding: 14px 16px 18px; }
        .awalp-drawer-fields { display: grid; grid-template-columns: max-content 1fr; column-gap: 14px; row-gap: 8px; font-size: 0.88rem; margin: 0 !important; }
        .awalp-drawer-field { display: contents; }
        .awalp-drawer-field dt { font-weight: 500 !important; color: #475569 !important; margin: 0 !important; }
        .awalp-drawer-field dd { color: #32373c !important; word-break: break-word; margin: 0 !important; }
        .awalp-drawer-dedication { margin-top: 14px; padding-top: 12px; border-top: 1px solid #e2e8f0; font-size: 0.85rem; font-style: italic; color: #64748b; }

        /* Drawer peek (collapsed handle) */
        .awalp-drawer-peek { position: absolute; top: 50%; right: 0; transform: translateY(-50%); display: flex; flex-direction: column; align-items: stretch; background: #fff; border: 1px solid #e2e8f0; border-right: none; border-radius: 8px 0 0 8px; box-shadow: -3px 0 10px rgba(15, 23, 42, 0.08); opacity: 0; pointer-events: none; transition: opacity 180ms ease-out; overflow: hidden; }
        .awalp-well-drawer[data-state="collapsed"] .awalp-drawer-peek { opacity: 1; pointer-events: auto; }
        .awalp-map-wrapper .awalp-drawer-peek-expand,
        .awalp-map-wrapper .awalp-drawer-peek-deselect {
            padding: 10px 12px !important; color: #475569 !important; font-size: 1rem !important; line-height: 1 !important;
            display: flex !important; align-items: center !important; justify-content: center !important;
            height: auto !important; width: auto !important; border-radius: 0 !important;
        }
        .awalp-map-wrapper .awalp-drawer-peek-expand { color: #7c3aed !important; font-weight: 700 !important; border-bottom: 1px solid #f1f5f9 !important; }
        .awalp-map-wrapper .awalp-drawer-peek-expand:hover,
        .awalp-map-wrapper .awalp-drawer-peek-deselect:hover { background: #f8fafc !important; }
        .awalp-drawer-peek-name { display: none; }
        .awalp-drawer-peek-chevron { font-weight: 700; color: #7c3aed; }

        @media (max-width: 700px) {
            .awalp-stats-section { padding: 28px 16px 16px; }
            .awalp-map-section { padding: 20px 12px 28px; }
            .awalp-stat { min-width: 120px; padding: 14px 16px; }
            .awalp-stat-num { font-size: 1.4rem; }
            #awalp-map { height: 420px; }
            .awalp-map-controls { gap: 14px; padding: 0 4px; }
            .awalp-legend { padding: 0 4px; }
            .awalp-search-control { width: 240px; left: 50px; }

            /* Mobile drawer: fixed to viewport bottom, content-sized, animated */
            .awalp-well-drawer { position: fixed; top: auto; left: 0; right: 0; bottom: 0; width: 100%; max-width: 100%; height: auto; max-height: 40vh; z-index: 1500; overflow: visible; pointer-events: none; }
            .awalp-well-drawer[data-state="hidden"] { display: block; }
            .awalp-drawer-body { position: relative; inset: auto; width: 100%; max-height: 40vh; border: 1px solid #e2e8f0; border-bottom: none; border-radius: 14px 14px 0 0; box-shadow: 0 -6px 20px rgba(15, 23, 42, 0.14); transform: translateY(0); opacity: 1; pointer-events: auto; transition: transform 260ms cubic-bezier(0.32, 0.72, 0.24, 1), opacity 200ms ease-out; }
            .awalp-drawer-content { max-height: calc(40vh - 88px); }
            .awalp-well-drawer[data-state="hidden"] .awalp-drawer-body,
            .awalp-well-drawer[data-state="collapsed"] .awalp-drawer-body { transform: translateY(calc(100% + 12px)); opacity: 0; pointer-events: none; }
            .awalp-drawer-peek { position: absolute; top: auto; bottom: 0; left: 0; right: 0; transform: none; flex-direction: row; justify-content: space-between; align-items: center; width: 100%; border: 1px solid #e2e8f0; border-bottom: none; border-radius: 14px 14px 0 0; box-shadow: 0 -3px 10px rgba(15, 23, 42, 0.10); padding: 4px 8px; opacity: 0; pointer-events: none; transition: opacity 200ms ease-out; }
            .awalp-well-drawer[data-state="collapsed"] .awalp-drawer-peek { opacity: 1; pointer-events: auto; }
            .awalp-map-wrapper .awalp-drawer-peek-expand { flex: 1 !important; justify-content: flex-start !important; gap: 10px !important; padding: 12px 14px !important; border-bottom: none !important; border-right: 1px solid #f1f5f9 !important; }
            .awalp-map-wrapper .awalp-drawer-peek-deselect { padding: 12px 18px !important; }
            .awalp-drawer-peek-name { display: inline; font-weight: 600; color: #2556a7; font-size: 0.92rem; max-width: 60vw; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        }

        @media (prefers-reduced-motion: reduce) {
            .awalp-search-results, .awalp-drawer-body, .awalp-drawer-peek, .awalp-well-marker { transition: none !important; }
        }
    </style>
    <div class="awalp-map-wrapper">
        <section class="awalp-stats-section">
            <div class="awalp-stats">
                <div class="awalp-stat"><div class="awalp-stat-num">90+</div><div class="awalp-stat-label">New Wells</div></div>
                <div class="awalp-stat"><div class="awalp-stat-num">105+</div><div class="awalp-stat-label">Repaired Wells</div></div>
                <div class="awalp-stat"><div class="awalp-stat-num">340K+</div><div class="awalp-stat-label">People Served</div></div>
            </div>
        </section>
        <section class="awalp-map-section">
            <div class="awalp-map-controls">
                <label><input type="checkbox" id="awalp-toggle-new" checked> New Wells <span style="color:#2556a7;">&#9679;</span></label>
                <label><input type="checkbox" id="awalp-toggle-repaired" checked> Repaired Wells <span style="color:#16A34A;">&#9679;</span></label>
            </div>
            <div class="awalp-map-frame">
                <div id="awalp-map"></div>

                <div class="awalp-search-control" id="awalp-search-control">
                    <div class="awalp-search-input-wrapper">
                        <svg class="awalp-search-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true">
                            <circle cx="10.5" cy="10.5" r="6" fill="none" stroke="currentColor" stroke-width="2"/>
                            <line x1="15" y1="15" x2="20" y2="20" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                        <input type="text" id="awalp-well-search" placeholder="Search by donor, village, or well #..." autocomplete="off" aria-label="Search wells" aria-expanded="false" aria-controls="awalp-search-results">
                        <button type="button" id="awalp-search-clear" class="awalp-search-clear" aria-label="Clear search">&times;</button>
                    </div>
                    <div id="awalp-search-results" class="awalp-search-results" role="listbox" aria-hidden="true" data-open="false"></div>
                </div>

                <aside class="awalp-well-drawer" id="awalp-well-drawer" role="dialog" aria-label="Well details" aria-hidden="true" data-state="hidden">
                    <div class="awalp-drawer-body">
                        <header class="awalp-drawer-header">
                            <div class="awalp-drawer-title-block">
                                <h3 class="awalp-drawer-title" id="awalp-drawer-title"></h3>
                                <div class="awalp-drawer-subtitle" id="awalp-drawer-subtitle"></div>
                            </div>
                            <button type="button" class="awalp-drawer-close" id="awalp-drawer-close" aria-label="Close well details">&times;</button>
                        </header>
                        <div class="awalp-drawer-content" id="awalp-drawer-content"></div>
                    </div>
                    <div class="awalp-drawer-peek">
                        <button type="button" class="awalp-drawer-peek-expand" id="awalp-drawer-peek-expand" aria-label="Show well details" aria-expanded="false">
                            <span class="awalp-drawer-peek-chevron" aria-hidden="true">&#x2039;</span>
                            <span class="awalp-drawer-peek-name" id="awalp-drawer-peek-name"></span>
                        </button>
                        <button type="button" class="awalp-drawer-peek-deselect" id="awalp-drawer-peek-deselect" aria-label="Deselect well">&times;</button>
                    </div>
                </aside>
            </div>
            <div class="awalp-legend">
                <div class="awalp-legend-item"><?php echo $droplet( '#2556a7' ); ?> New Well</div>
                <div class="awalp-legend-item"><?php echo $droplet( '#16A34A' ); ?> Repaired Well</div>
                <div class="awalp-legend-item"><?php echo $droplet( '#94a3b8' ); ?> Inactive / Failed</div>
                <div class="awalp-legend-item"><?php echo $droplet( '#7c3aed' ); ?> Selected</div>
            </div>
        </section>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'awalp_map', 'awalp_map_shortcode' );





?>
