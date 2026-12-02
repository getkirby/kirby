<template>
	<k-field
		:class="['k-line-field', $attrs.class]"
		:name="name"
		:style="$attrs.style"
		:type="type"
	>
		<hr />
	</k-field>
</template>

<script>
import { name, type } from "@/mixins/props.js";

/**
 * @example
 * <k-line-field />
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [name, type],
	inheritAttrs: false
};
</script>

<style>
.k-line-field {
	display: flex;
	align-items: center;
	height: 3rem;
}
.k-line-field hr {
	flex-grow: 1;
	height: 1px;
	background: var(--color-border);
}
</style>
