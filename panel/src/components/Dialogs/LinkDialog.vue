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
					label: window.panel.t("link"),
					type: "link",
					placeholder: window.panel.t("url.placeholder"),
					icon: "url"
				},
				title: {
					label: window.panel.t("title"),
					type: "text",
					icon: "title"
				},
				target: {
					label: window.panel.t("open.newWindow"),
					type: "toggle",
					text: [window.panel.t("no"), window.panel.t("yes")]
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
				...this.value,
				target: Boolean(this.value.target ?? false)
			}
		};
	},
	methods: {
		submit() {
			let permalink = "/@/$1/";

			if (
				this.values.href.startsWith("page://") &&
				window.panel.language.code &&
				window.panel.language.default === false &&
				window.panel.language.hasCustomDomain === false
			) {
				permalink = "/" + window.panel.language.code + permalink;
			}

			const href = this.values.href.replace(/(file|page):\/\//, permalink);

			this.$emit("submit", {
				...this.values,
				href,
				target: this.values.target ? "_blank" : null
			});
		}
	}
};
</script>
