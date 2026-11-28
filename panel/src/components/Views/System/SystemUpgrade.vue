<template>
	<k-section :headline="headline" :link="link">
		<issues :issues="issues" />
	</k-section>
</template>

<script>
import Issues from "./SystemIssues.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.7.0
 * @internal
 */
export default {
	components: {
		Issues
	},
	props: {
		headline: String,
		issues: Array,
		link: String
	}
};
</script>
