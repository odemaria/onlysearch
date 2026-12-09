<?php
// Creates sample products with the WooCommerce CRUD API (run with wp eval-file).
$rows = array(
	array( 'Pipeta Revolution 6% gatos 2,6 a 7,5 kg', 12990, 'instock', 'REV-G26', 'Antiparasitarios', '' ),
	array( 'Bravecto Perros 10 a 20 kg', 32990, 'instock', 'BRV-1020', 'Antiparasitarios', 29990 ),
	array( 'NexGard Spectra perros 7,6 a 15 kg', 15990, 'outofstock', 'NXG-0715', 'Antiparasitarios', '' ),
	array( 'Superpet Omega Perro Adulto 3 kg', 8990, 'instock', 'SUP-OMEGA', 'Alimentos', '' ),
	array( 'Champú Regepipel Plus 250 ml', 11990, 'instock', 'REG-PLUS', 'Higiene', '' ),
	array( 'Collar Isabelino N°3', 4990, 'onbackorder', 'COL-ISA3', 'Accesorios', '' ),
	array( 'Drontal Puppy suspensión oral 50 ml', 9990, 'instock', 'DRO-PUP', 'Antiparasitarios', '' ),
	array( 'Hemolitan Pet 60 ml', 10990, 'instock', 'HEM-60', 'Suplementos', '' ),
	array( 'Arena sanitaria para gatos 10 kg', 7990, 'instock', 'ARE-10', 'Higiene', '' ),
	array( 'Juguete pelota para perro', 2990, 'instock', 'JUG-PEL', 'Juguetes', '' ),
);
foreach ( $rows as $r ) {
	list( $name, $price, $stock, $sku, $cat, $sale ) = $r;
	if ( wc_get_product_id_by_sku( $sku ) ) {
		continue;
	}
	$term = term_exists( $cat, 'product_cat' );
	if ( ! $term ) {
		$term = wp_insert_term( $cat, 'product_cat' );
	}
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_regular_price( $price );
	if ( $sale ) {
		$p->set_sale_price( $sale );
	}
	$p->set_sku( $sku );
	$p->set_stock_status( $stock );
	$p->set_category_ids( array( (int) $term['term_id'] ) );
	$p->set_status( 'publish' );
	$p->save();
	echo "  $name\n";
}
