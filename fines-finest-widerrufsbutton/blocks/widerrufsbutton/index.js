/**
 * Block „Widerrufsbutton“ im Editor: nur ein Platzhalter, die Ausgabe macht der Server.
 * Ohne Build-Schritt, nur mit den Globalen von WordPress.
 */
( function ( blocks, element, i18n, components, blockEditor ) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType( 'fines-finest/widerrufsbutton', {
		edit: function () {
			var props = blockEditor.useBlockProps();
			return el(
				'div',
				props,
				el(
					components.Placeholder,
					{
						icon: 'undo',
						label: __( 'Withdrawal button', 'fines-finest-widerrufsbutton' ),
						instructions: __( 'The withdrawal form appears here on the website. Texts and colours come from the plugin settings.', 'fines-finest-widerrufsbutton' )
					}
				)
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.components, window.wp.blockEditor ) );
