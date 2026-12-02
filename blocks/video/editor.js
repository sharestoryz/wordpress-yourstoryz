( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var Placeholder = wp.components.Placeholder;
	var ServerSideRender = wp.serverSideRender;

	function EmptyPlaceholder() {
		return el( Placeholder, { icon: 'video-alt3', label: __( 'Story video', 'yourstoryz' ) } );
	}

	wp.blocks.registerBlockType( 'yourstoryz/video', {
		edit: function () {
			return el(
				'div',
				useBlockProps(),
				el( ServerSideRender, {
					block: 'yourstoryz/video',
					EmptyResponsePlaceholder: EmptyPlaceholder,
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
