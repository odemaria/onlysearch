#!/bin/sh
# Installs WordPress, WooCommerce and sample products, then activates OnlySearch.
set -e
cd /var/www/html
until wp db check >/dev/null 2>&1; do echo "esperando la base de datos…"; sleep 2; done

if ! wp core is-installed 2>/dev/null; then
  wp core install --url=http://localhost:8095 --title="OnlySearch dev" \
    --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
fi
wp language core install es_CL --activate || true
wp plugin install woocommerce --activate
wp option update woocommerce_currency CLP
wp option update woocommerce_price_num_decimals 0
wp option update woocommerce_price_thousand_sep .
wp option update woocommerce_price_decimal_sep ,
wp option update woocommerce_coming_soon no
wp rewrite structure '/%postname%/' --hard

wp eval-file /sample-products.php

wp plugin activate onlysearch
wp eval 'print_r( OnlySearch_Index::rebuild() );'

# A page with both layouts to try them.
if [ -z "$(wp post list --post_type=page --name=prueba-buscador --field=ID)" ]; then
  wp post create --post_type=page --post_status=publish --post_title="Prueba buscador" --post_name=prueba-buscador \
    --post_content='<!-- wp:shortcode -->[onlysearch]<!-- /wp:shortcode --><!-- wp:paragraph --><p>Barra:</p><!-- /wp:paragraph --><!-- wp:shortcode -->[onlysearch layout="bar"]<!-- /wp:shortcode -->'
fi
echo "Listo: http://localhost:8095/prueba-buscador/  (admin / admin)"
