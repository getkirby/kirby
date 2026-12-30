<template>
	<k-form-dialog
		v-bind="$props"
		:value="values"
		@cancel="$emit('cancel')"
		@input="values = $event"
		@submit="submit"
	/>
</template>

<script>
import Dialog from "@/mixins/dialog.js";
import { props as FieldsProps } from "./Elements/Fields.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [Dialog, FieldsProps],
	props: {
		fields: {
			default: () => ({
				href: {
					label: window.panel.t("email"),
					type: "email",
					icon: "email"
				},
				title: {
					label: window.panel.t("title"),
					type: "text",
					icon: "title"
				}
			}),
			type: [Array, Object]
		},
		size: {
			default: "medium",
			type: String
		},
		submitButton: {
			default: () => window.panel.t("insert"),
			type: [Boolean, String, Object]
		}
	},
	emits: ["cancel", "submit"],
	data() {
		return {
			values: {
				href: "",
				title: null,
				...this.value
			}
		};
	},
	methods: {
		submit() {
			this.$emit("submit", this.values);
		}
	}
};
</script>
