<template>
	<k-field
		:id="id"
		:help="help"
		:input="false"
		:label="label"
		:name="name"
		type="stats"
		class="k-stats-field"
	>
		<k-stats :reports="reports" :size="size" />
	</k-field>
</template>

<script>
import { help, id, label, name } from "@/mixins/props.js";
import { props as statsProps } from "@/components/Layout/Stats.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [help, id, label, name, statsProps]
};
</script>
