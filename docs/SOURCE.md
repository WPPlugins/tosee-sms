# Source and third-party assets

All first-party PHP, JavaScript and CSS is distributed in editable form. The browser loads the same readable files under assets/. No compilation or build dependency is required. JavaScript formatting in 2.12.2 was performed with Prettier; an AST comparison verified that formatting did not change JavaScript semantics. Prettier is a development formatting tool, not a runtime or build requirement.

## Leaflet 1.9.4

- Distributed assets: assets/vendor/leaflet/leaflet.js, leaflet.css and images.
- Readable corresponding distribution source: assets/vendor/leaflet/leaflet-src.js.
- Source repository and build instructions: https://github.com/Leaflet/Leaflet/tree/v1.9.4
- Release: https://github.com/Leaflet/Leaflet/releases/tag/v1.9.4
- License: BSD-2-Clause, bundled in assets/vendor/leaflet/LICENSE.
- The plugin serves the library locally. Loading Leaflet does not itself contact a CDN. Map tiles are a separate service documented in readme.txt.

## Iranian city data

assets/iran-cities.json is readable data shipped locally; its MIT license and attribution are in assets/vendor/iran-cities-LICENSE. No remote location search request is made by this data lookup.

## WordPress and WooCommerce

WordPress-provided jQuery and WooCommerce scripts are enqueued as dependencies rather than copied into this plugin. WooCommerce owns its cart, checkout and account template rendering.
