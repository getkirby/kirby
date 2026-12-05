<template>
	<k-field
		:class="['k-headline-field', $attrs.class]"
		:help="help"
		:name="name"
		:style="$attrs.style"
		:type="type"
	>
		<template #header>
			<k-headline class="h2">
				{{ label }}
			</k-headline>
		</template>
	</k-field>
</template>

<script>
import { help, label, name, type } from "@/mixins/props.js";

/**
 * @example
 * <k-headline-field label="This is a headline" />
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [help, label, name, type],
	inheritAttrs: false
};
</script>

<style>
.k-headline-field {
	position: relative;
	padding-top: 1.5rem;
}
/* don't add the top padding,
if the headline is the very first form element */
.k-fieldset > .k-grid .k-column:first-child .k-headline-field {
	padding-top: 0;
}

.k-headline-field h2.k-headline {
	font-weight: var(--font-normal);
}

.k-headline-field footer {
	margin-top: var(--spacing-2);
}
</style>
