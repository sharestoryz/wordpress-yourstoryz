( function ( wp ) {
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;

	wp.hooks.addFilter( 'blocks.registerBlockType', 'yourstoryz/current-story-inserter', function ( settings, name ) {
		if ( name !== 'yourstoryz/current-story' || window.pagenow === 'site-editor' ) {
			return settings;
		}

		return Object.assign( {}, settings, {
			supports: Object.assign( {}, settings.supports, { inserter: false } ),
		} );
	} );

	wp.blocks.registerBlockType( 'yourstoryz/current-story', {
		edit: function () {
			return el( 'div', useBlockProps(), el( ServerSideRender, { block: 'yourstoryz/current-story' } ) );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
