<?php

declare( strict_types=1 );

class WP_Post {
	/** @var int */
	public $ID;

	/** @var string */
	public $post_title = 'Template';

	public function __construct( $id ) {
		$this->ID = $id;
	}
}
