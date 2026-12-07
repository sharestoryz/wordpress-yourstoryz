( function ( wp ) {
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var decodeEntities = wp.htmlEntities.decodeEntities;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var ComboboxControl = wp.components.ComboboxControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;

	function toOption( tag ) {
		return { value: tag.slug, label: decodeEntities( tag.name ) };
	}

	function TagPicker( props ) {
		var searchState = useState( '' );
		var search = searchState[ 0 ];
		var setSearch = searchState[ 1 ];
		var resultsState = useState( [] );
		var results = resultsState[ 0 ];
		var setResults = resultsState[ 1 ];
		var currentState = useState( null );
		var current = currentState[ 0 ];
		var setCurrent = currentState[ 1 ];

		useEffect( function () {
			var timer = setTimeout( function () {
				wp.apiFetch( {
					path:
						'/wp/v2/tags?search=' +
						encodeURIComponent( search ) +
						'&per_page=20&_fields=id,slug,name',
				} )
					.then( function ( tags ) {
						setResults( tags.map( toOption ) );
					} )
					.catch( function () {
						setResults( [] );
					} );
			}, 300 );

			return function () {
				clearTimeout( timer );
			};
		}, [ search ] );

		useEffect( function () {
			if ( ! props.value ) {
				setCurrent( null );
				return;
			}

			wp.apiFetch( {
				path: '/wp/v2/tags?slug=' + encodeURIComponent( props.value ) + '&_fields=id,slug,name',
			} )
				.then( function ( tags ) {
					setCurrent( tags.length ? toOption( tags[ 0 ] ) : null );
				} )
				.catch( function () {
					setCurrent( null );
				} );
		}, [ props.value ] );

		var options = results.filter( function ( option ) {
			return ! current || option.value !== current.value;
		} );

		if ( current ) {
			options = [ current ].concat( options );
		}

		options.unshift( { value: '', label: __( 'All tags', 'yourstoryz' ) } );

		return el( ComboboxControl, {
			label: __( 'Tag', 'yourstoryz' ),
			value: props.value,
			options: options,
			onFilterValueChange: setSearch,
			onChange: function ( value ) {
				props.onChange( value || '' );
			},
		} );
	}

	wp.blocks.registerBlockType( 'yourstoryz/latest-stories', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'yourstoryz' ) },
						el( RangeControl, {
							label: __( 'Number of stories', 'yourstoryz' ),
							value: attributes.count,
							min: 1,
							max: 24,
							onChange: function ( value ) {
								setAttributes( { count: value } );
							},
						} ),
						el( RangeControl, {
							label: __( 'Columns', 'yourstoryz' ),
							value: attributes.columns,
							min: 1,
							max: 4,
							onChange: function ( value ) {
								setAttributes( { columns: value } );
							},
						} ),
						el( TagPicker, {
							value: attributes.tag,
							onChange: function ( value ) {
								setAttributes( { tag: value } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show link to all stories', 'yourstoryz' ),
							checked: attributes.showArchiveLink,
							onChange: function ( value ) {
								setAttributes( { showArchiveLink: value } );
							},
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					el( ServerSideRender, {
						block: 'yourstoryz/latest-stories',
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
