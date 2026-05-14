( function ( blocks, element, components, blockEditor, serverSideRender ) {
	var el = element.createElement;
	var InspectorControls = blockEditor.InspectorControls;
	var CheckboxControl = components.CheckboxControl;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var TextControl = components.TextControl;
	var ServerSideRender = serverSideRender;

	blocks.registerBlockType( 'advanced-odds-comparison/odds-table', {
		title: 'Odds Comparison',
		icon: 'chart-bar',
		category: 'widgets',
		attributes: {
			bookmakers: { type: 'array', default: [] },
			market: { type: 'string', default: 'match-winner' },
			event: { type: 'string', default: '' },
			oddsFormat: { type: 'string', default: 'decimal' },
			sourceUrl: { type: 'string', default: '' }
		},
		edit: function ( props ) {
			var attrs = props.attributes;
			var bookmakerOptions = aocBlockData.bookmakers || {};
			var marketOptions = Object.keys( aocBlockData.markets || {} ).map( function ( key ) {
				return { label: aocBlockData.markets[ key ], value: key };
			} );
			var selected = attrs.bookmakers.length ? attrs.bookmakers : Object.keys( bookmakerOptions );

			function toggleBookmaker( key, checked ) {
				var next = selected.filter( function ( item ) {
					return item !== key;
				} );

				if ( checked ) {
					next.push( key );
				}

				props.setAttributes( { bookmakers: next } );
			}

			return el(
				'div',
				{},
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: 'Odds settings', initialOpen: true },
						el( TextControl, {
							label: 'Event label',
							value: attrs.event,
							onChange: function ( value ) {
								props.setAttributes( { event: value } );
							}
						} ),
						el( TextControl, {
							label: 'Source URL override',
							value: attrs.sourceUrl,
							onChange: function ( value ) {
								props.setAttributes( { sourceUrl: value } );
							}
						} ),
						el( SelectControl, {
							label: 'Market',
							value: attrs.market,
							options: marketOptions,
							onChange: function ( value ) {
								props.setAttributes( { market: value } );
							}
						} ),
						el( SelectControl, {
							label: 'Odds format',
							value: attrs.oddsFormat,
							options: [
								{ label: 'Decimal', value: 'decimal' },
								{ label: 'Fractional', value: 'fractional' },
								{ label: 'American', value: 'american' }
							],
							onChange: function ( value ) {
								props.setAttributes( { oddsFormat: value } );
							}
						} )
					),
					el(
						PanelBody,
						{ title: 'Bookmakers', initialOpen: false },
						Object.keys( bookmakerOptions ).map( function ( key ) {
							return el( CheckboxControl, {
								key: key,
								label: bookmakerOptions[ key ].name,
								checked: selected.indexOf( key ) !== -1,
								onChange: function ( checked ) {
									toggleBookmaker( key, checked );
								}
							} );
						} )
					)
				),
				el( ServerSideRender, {
					block: 'advanced-odds-comparison/odds-table',
					attributes: attrs
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.element, window.wp.components, window.wp.blockEditor, window.wp.serverSideRender );
