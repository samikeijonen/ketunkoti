/**
 * Editor view of the Salkun yhteenveto block.
 *
 * Shows the server-rendered table, so the editor sees the same figures as
 * visitors. The table caption and the grouping (owners or apartment types) are
 * edited in the block sidebar. Before there is a snapshot to show, a
 * placeholder tells what to do.
 */

import {
	Disabled,
	PanelBody,
	Placeholder,
	SelectControl,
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
 * Renders the notice shown while no snapshot has apartment types.
 *
 * @return {Element} Placeholder element.
 */
function EmptyTypePlaceholder() {
	return (
		<Placeholder
			icon="portfolio"
			label={ __( 'Salkun yhteenveto', 'ketunkoti-blocks' ) }
			instructions={ __(
				'Asuntotyypeistä ei ole vielä tilannekuvaa. Aseta asunnoille tyypit ja tallenna tilannekuva Salkku → Yhteenveto -sivulla.',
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
							'Tyhjänä otsikko on "Salkun yhteenveto" tai asuntotyypeittäin ryhmiteltynä "Asuntotyypeittäin".',
							'ketunkoti-blocks'
						) }
						value={ attributes.caption }
						onChange={ ( caption ) => setAttributes( { caption } ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Ryhmittely', 'ketunkoti-blocks' ) }
						value={ attributes.groupBy }
						options={ [
							{
								label: __(
									'Omistajittain',
									'ketunkoti-blocks'
								),
								value: 'owner',
							},
							{
								label: __(
									'Asuntotyypeittäin',
									'ketunkoti-blocks'
								),
								value: 'type',
							},
						] }
						onChange={ ( groupBy ) => setAttributes( { groupBy } ) }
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
						EmptyResponsePlaceholder={
							'type' === attributes.groupBy
								? EmptyTypePlaceholder
								: EmptyPlaceholder
						}
					/>
				</Disabled>
			</div>
		</>
	);
}
