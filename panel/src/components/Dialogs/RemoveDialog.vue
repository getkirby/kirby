<template>
	<k-text-dialog
		ref="dialog"
		v-bind="$props"
		@cancel="$emit('cancel')"
		@submit="$emit('submit')"
	>
		<slot />
	</k-text-dialog>
</template>

<script>
import TextDialog from "./TextDialog.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [TextDialog],
	props: {
		icon: {
			default: "trash",
			type: String
		},
		submitButton: {
			default: () => window.panel.t("delete"),
			type: [Boolean, String, Object]
		},
		theme: {
			default: "negative",
			type: String
		}
	},
	emits: ["cancel", "submit"]
};
</script>
