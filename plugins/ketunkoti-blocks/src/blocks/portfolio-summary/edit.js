/**
 * Editor view of the Salkun yhteenveto block.
 *
 * Shows the server-rendered table, so the editor sees the same figures as
 * visitors. The table caption is edited in the block sidebar. Before the
 * first snapshot exists, a placeholder tells where to save one.
 */

import {
	Disabled,
	PanelBody,
	Placeholder,
	TextControl,
} from '@wordpress/components';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import { ServerSideRender } from '@wordpress/server-side-render';

/**
 * Renders the notice shown while the portfolio has no snapshot.
 *
 * @return {Element} Placeholder element.
 */
function EmptyPlaceholder() {
	return (
		<Placeholder
			icon="portfolio"
			label={ __( 'Salkun yhteenveto', 'ketunkoti-blocks' ) }
			instructions={ __(
				'Salkusta ei ole vielä tilannekuvaa. Tallenna tilannekuva Salkku → Yhteenveto -sivulla.',
				'ketunkoti-blocks'
			) }
		/>
	);
}

/**
 * Renders the block in the editor.
 *
 * @param {Object}                  props               Block props.
 * @param {string}                  props.name          Block name.
 * @param {Object}                  props.attributes    Block attributes.
 * @param {(attrs: Object) => void} props.setAttributes Updates the attributes.
 * @return {Element} Editor element.
 */
export default function Edit( { name, attributes, setAttributes } ) {
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Asetukset', 'ketunkoti-blocks' ) }>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Taulukon otsikko', 'ketunkoti-blocks' ) }
						help={ __(
							'Tyhjänä otsikko on "Salkun yhteenveto".',
							'ketunkoti-blocks'
						) }
						value={ attributes.caption }
						onChange={ ( caption ) => setAttributes( { caption } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<Disabled>
					<ServerSideRender
						block={ name }
						attributes={ attributes }
						// Colour, spacing and font size are already on the editor
						// wrapper from useBlockProps(); sending them would apply them twice.
						skipBlockSupportAttributes
						EmptyResponsePlaceholder={ EmptyPlaceholder }
					/>
				</Disabled>
			</div>
		</>
	);
}
