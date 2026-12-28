<template>
	<k-form-dialog
		v-bind="$props"
		:value="values"
		@cancel="$emit('cancel')"
		@input="input"
		@submit="submit"
	/>
</template>

<script>
import { types } from "@/helpers/link";
import Dialog from "@/mixins/dialog.js";
import { props as FieldsProps } from "./Elements/Fields.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [Dialog, FieldsProps],
	props: {
		// eslint-disable-next-line vue/require-prop-types
		fields: {
			default: () => ({
				href: {
					label: window.panel.t("email"),
					type: "text",
					icon: "email",
					pattern: types().email.pattern,
					placeholder: types().email.placeholder
				},
				title: {
					label: window.panel.t("title"),
					type: "text",
					icon: "title"
				}
			})
		},
		// eslint-disable-next-line vue/require-prop-types
		size: {
			default: "medium"
		},
		// eslint-disable-next-line vue/require-prop-types
		submitButton: {
			default: () => window.panel.t("insert")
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
		/**
		 * @since 6.1.0
		 */
		input(values) {
			this.values = { ...values, href: values.href?.trim() };
		},
		submit() {
			this.$emit("submit", this.values);
		}
	}
};
</script>
