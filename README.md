# OnlySearch

Free, instant product search for WooCommerce.

**[Download the latest version](https://github.com/odemaria/onlysearch/releases/latest)** (the `onlysearch-x.y.z.zip` file) and upload it in WordPress → Plugins → Add New → Upload Plugin.

Most search plugins send one request to your server per keystroke, and every request boots WordPress. On shared hosting that is 1–3 seconds per search, and it fails completely when the server has a bad moment.

OnlySearch works differently:

- It saves your catalog as a small static JSON file (about 20 KB for 100 products).
- The visitor's browser downloads that file once.
- Results then appear **while typing, in under a millisecond**, without asking the server anything.

It does not need any paid add-on, external service or account.

## Features

- **Two layouts:**
  - a magnifier icon that opens the search box (full screen on phones);
  - a search bar that is always visible.
- **Forgiving matching:**
  - accents, case and symbols are ignored («champu» finds «Champú»);
  - words can come in any order («gato pipeta»);
  - partial words work («brav» finds «Bravecto»);
  - a plural in the query also matches the singular in the name.
- **Searches by more than the name:** SKU, barcode (GTIN) and category name.
- **Each result shows** the photo, the price (with the old price struck out when on sale) and an «Out of stock» label. Out-of-stock products can go last (the default), mix with the rest, or be hidden.
- **The index updates by itself** when a product is created, edited or deleted, or when its price, stock, status or category changes. It is also rebuilt every hour as a safety net.
- **Works with page caches** (LiteSpeed, WP Rocket…). The browser revalidates the index file with a fast `304`, so prices and stock stay current.
- **Accessible:** it follows the ARIA combobox pattern, supports the keyboard (↑ ↓ Enter Esc) and announces results to screen readers.
- **Configurable** from WooCommerce → OnlySearch: colors, number of results, minimum characters, texts and image size.
- **Translations:** English and Spanish are included (any `es_*` locale uses the Spanish file).
- **Light:** no jQuery, about 6 KB of JS and 3 KB of CSS.

## Usage

1. Install and activate the plugin. WooCommerce is required.
2. Add a Shortcode block or widget where you want the search:

```
[onlysearch]                 magnifier icon
[onlysearch layout="bar"]    search bar always visible
[onlysearch placeholder="Find your pet's food…"]
```

Pressing Enter, or clicking «View all results», opens the normal WooCommerce search page.

## How it works

| Piece | File |
|---|---|
| Builds the index in `wp-content/uploads/onlysearch/index.json` | `includes/class-onlysearch-index.php` |
| Shortcode and assets | `includes/class-onlysearch-frontend.php` |
| Matching and ranking (no DOM, unit tested) | `assets/onlysearch-core.js` |
| Search box UI | `assets/onlysearch.js`, `assets/onlysearch.css` |
| Settings page | `includes/class-onlysearch-admin.php` |

If the uploads folder is not writable, the browser uses the REST endpoint `/wp-json/onlysearch/v1/index` instead.

Index item keys are short to keep the file small:

| Key | Meaning |
|---|---|
| `i` | id |
| `n` | name |
| `u` | url |
| `p` | price |
| `r` | regular price, only when on sale |
| `m` | image |
| `s` | stock: `1` in stock, `0` out of stock, `2` backorder |
| `k` | SKUs and GTINs |
| `c` | category names |

The index is meant for catalogs of up to a few thousand products. At 5,000 products it is roughly 1 MB, downloaded once per session.

## Development

```bash
node --test tests/core.test.js      # matching and ranking tests
python tools/make_mo.py             # compile translations
python tools/build_zip.py           # dist/onlysearch-x.y.z.zip, ready to upload

# Local WordPress + WooCommerce with sample products:
cd dev
docker compose up -d
docker compose run --rm cli sh /setup.sh
# → http://localhost:8095/prueba-buscador/   (admin / admin)
```

## Credits

Made by [HDTI](https://hdti.cl), a software consultancy in Chile. OnlySearch runs in production on a WooCommerce veterinary store.

Need help with WooCommerce or custom software? [hdti.cl](https://hdti.cl)

## License

GPL-2.0-or-later.
