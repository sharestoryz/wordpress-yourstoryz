( function ( wp ) {
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;

	wp.hooks.addFilter( 'blocks.registerBlockType', 'yourstoryz/all-stories-inserter', function ( settings, name ) {
		if ( name !== 'yourstoryz/all-stories' || window.pagenow === 'site-editor' ) {
			return settings;
		}

		return Object.assign( {}, settings, {
			supports: Object.assign( {}, settings.supports, { inserter: false } ),
		} );
	} );

	wp.blocks.registerBlockType( 'yourstoryz/all-stories', {
		edit: function () {
			return el( 'div', useBlockProps(), el( ServerSideRender, { block: 'yourstoryz/all-stories' } ) );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
