<?php

declare( strict_types=1 );

use PHPUnit\Framework\TestCase;

/**
 * @backupGlobals enabled
 */
final class MetaboxTest extends TestCase {
	public function test_save_preserves_backslashes_in_html_and_css(): void {
		$html                       = '<input pattern="\d+">';
		$css                        = '.icon::before { content: "\2192"; }';
		$_POST['htl_template_html'] = wp_slash( $html );
		$_POST['htl_template_css']  = wp_slash( $css );
		$save                       = new ReflectionMethod( HTL_Metabox::class, 'save_template_content' );
		$save->invoke( new HTL_Metabox(), 12 );
		self::assertSame( $html, get_post_meta( 12, HTL_Metabox::META_HTML, true ) );
		self::assertSame( $css, get_post_meta( 12, HTL_Metabox::META_CSS, true ) );
	}

	public function test_picker_saves_theme_exception_and_preserves_it_when_field_is_missing(): void {
		$save                     = new ReflectionMethod( HTL_Metabox::class, 'save_template_picker' );
		$_POST['htl_template_id'] = '-1';
		$save->invoke( new HTL_Metabox(), 7 );
		self::assertSame( -1, (int) get_post_meta( 7, HTL_Metabox::META_TEMPLATE_ID, true ) );
		unset( $_POST['htl_template_id'] );
		$save->invoke( new HTL_Metabox(), 7 );
		self::assertSame( -1, (int) get_post_meta( 7, HTL_Metabox::META_TEMPLATE_ID, true ) );
		$_POST['htl_template_id'] = '0';
		$save->invoke( new HTL_Metabox(), 7 );
		self::assertSame( 0, (int) get_post_meta( 7, HTL_Metabox::META_TEMPLATE_ID, true ) );
	}

	public function test_copy_failure_keeps_internal_errors_out_of_the_response(): void {
		$_REQUEST['template_id']            = 12;
		$GLOBALS['htl_test_post_types'][12] = HTL_Post_Type::SLUG;
		$GLOBALS['htl_test_posts'][12]      = new WP_Post( 12 );
		$GLOBALS['htl_test_insert_error']   = new class() {
			public function get_error_message() {
				return 'Internal storage details';
			}
		};
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Could not create the template copy.' );
		( new HTL_Metabox() )->handle_duplicate();
	}

	public function test_copy_preserves_backslashes(): void {
		$meta                               = array(
			HTL_Metabox::META_HTML => '<input pattern="\d+">',
			HTL_Metabox::META_CSS  => '.icon::before { content: "\2192"; }',
		);
		$_REQUEST['template_id']            = 12;
		$GLOBALS['htl_test_post_types'][12] = HTL_Post_Type::SLUG;
		$GLOBALS['htl_test_posts'][12]      = new WP_Post( 12 );
		$GLOBALS['htl_test_meta'][12]       = $meta;
		try {
			( new HTL_Metabox() )->handle_duplicate();
			self::fail( 'Expected a redirect to the copy.' );
		} catch ( UnexpectedValueException $redirect ) {
			self::assertSame( 'edit', $redirect->getMessage() );
			self::assertSame( $meta, $GLOBALS['htl_test_meta'][13] );
		}
	}
}
