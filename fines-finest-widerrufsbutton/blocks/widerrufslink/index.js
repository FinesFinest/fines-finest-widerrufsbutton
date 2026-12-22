/**
 * Block „Link zum Widerruf“ im Editor. Auf der Website gibt der Server den Link aus.
 * Ohne Build-Schritt, nur mit den Globalen von WordPress.
 */
( function ( blocks, element, i18n, blockEditor, components ) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'fines-finest/widerrufslink', {
		edit: function () {
			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Withdrawal link', 'fines-finest-widerrufsbutton' ) },
						el( 'p', null, __( 'Visitors see this link as soon as the withdrawal page is published and the settings are complete.', 'fines-finest-widerrufsbutton' ) )
					)
				),
				el(
					'div',
					blockEditor.useBlockProps(),
					el( 'span', { style: { fontWeight: 700, textDecoration: 'underline' } }, 'Vertrag widerrufen' )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor, window.wp.components ) );
