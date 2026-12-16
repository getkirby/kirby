<template>
	<k-string-input
		v-bind="$props"
		:class="['k-tel-input', $attrs.class]"
		:style="$attrs.style"
		type="tel"
		@input="$emit('input', $event)"
	/>
</template>

<script>
import StringInput, { props as StringInputProps } from "./StringInput.vue";

export const props = {
	mixins: [StringInputProps],
	props: {
		autocomplete: {
			default: "tel"
		},
		placeholder: {
			default: () => window.panel.t("tel.placeholder")
		}
	}
};

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [StringInput, props],
	emits: ["input"]
};
</script>
