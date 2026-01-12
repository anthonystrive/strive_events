const $ = window.jQuery;
const l10n = window.GSProductConfiguratorFormEditorl10n;

export default class GSPCFormEditor {
	constructor() {
		window.gform.addFilter(
			'gform_conditional_logic_fields',
			this.addConditionalLogicField
		);
	}

	addConditionalLogicField = (
		ruleFields: GFConditionalLogicRuleField[],
		form: GFForm,
		selectedFieldId: number
	) => {
		// Do not add conditional logic rules if there isn't a GSPC feed on this form.
		if (!window.GSProductConfiguratorFormEditorl10n.hasFeed) {
			return ruleFields;
		}

		for (const [name, label] of Object.entries(
			window.GSProductConfiguratorFormEditorl10n.wcAttributes
		)) {
			ruleFields.push({
				label: l10n.strings.conditionalLogicProductVariation.replace(
					'%s',
					label
				),
				value: 'gspc_product_variation_' + name,
			});
		}

		ruleFields.push({
			label: l10n.strings.conditionalLogicQuantity,
			value: 'gspc_quantity',
		});

		return ruleFields;
	};
}

window.GSProductConfiguratorFormEditor = new GSPCFormEditor();
