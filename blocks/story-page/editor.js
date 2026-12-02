( function ( wp ) {
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var ServerSideRender = wp.serverSideRender;

	wp.hooks.addFilter( 'blocks.registerBlockType', 'yourstoryz/story-page-inserter', function ( settings, name ) {
		if ( name !== 'yourstoryz/story-page' || window.pagenow === 'site-editor' ) {
			return settings;
		}

		return Object.assign( {}, settings, {
			supports: Object.assign( {}, settings.supports, { inserter: false } ),
		} );
	} );

	wp.blocks.registerBlockType( 'yourstoryz/story-page', {
		edit: function ( props ) {
			var attributes = props.attributes;

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'yourstoryz' ) },
						el( SelectControl, {
							label: __( 'View', 'yourstoryz' ),
							value: attributes.view,
							options: [
								{ label: __( 'Story', 'yourstoryz' ), value: 'single' },
								{ label: __( 'Story overview', 'yourstoryz' ), value: 'archive' },
							],
							onChange: function ( value ) {
								props.setAttributes( { view: value } );
							},
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					el( ServerSideRender, {
						block: 'yourstoryz/story-page',
						attributes: attributes,
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
