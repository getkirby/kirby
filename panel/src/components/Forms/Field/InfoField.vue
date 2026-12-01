<template>
	<k-field
		:class="['k-info-field', $attrs.class]"
		:help="help"
		:name="name"
		:style="$attrs.style"
		:type="type"
	>
		<template #header>
			<k-headline v-if="label">{{ label }}</k-headline>
		</template>

		<k-box :icon="icon" :theme="theme">
			<k-text :text="text" />
		</k-box>
	</k-field>
</template>

<script>
import { help, label, name, type } from "@/mixins/props.js";

/**
 * @example
 * <k-info-field label="Info" text="This is a nice info text" />
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [help, label, name, type],
	inheritAttrs: false,
	props: {
		/**
		 * Sets an icon for the info box.
		 */
		icon: String,
		/**
		 * Sets the info text. You can use HTML here to format the info.
		 */
		text: String,
		/**
		 * The info box can have different styles/themes.
		 * @values The themes are inherited from the `<k-box>` component.
		 */
		theme: {
			type: String,
			default: "info"
		}
	}
};
</script>

<style>
.k-info-field .k-headline {
	padding-bottom: 0.75rem;
	line-height: 1.25rem;
}
</style>
