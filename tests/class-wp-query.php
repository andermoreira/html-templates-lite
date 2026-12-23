<?php

declare( strict_types=1 );

class WP_Query {
	/** @var WP_Post[] */
	public $posts;

	public function __construct( $args ) {
		$GLOBALS['htl_test_query'] = $args;
		$this->posts               = $GLOBALS['htl_test_items'] ?? array();
	}
}
