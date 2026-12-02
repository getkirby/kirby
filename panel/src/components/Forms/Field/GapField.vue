<template>
	<k-field
		:class="['k-gap-field', $attrs.class]"
		:name="name"
		:style="$attrs.style"
		:type="type"
	/>
</template>

<script>
import { name, type } from "@/mixins/props.js";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [name, type],
	inheritAttrs: false
};
</script>
