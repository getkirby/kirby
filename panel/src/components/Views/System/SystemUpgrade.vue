<template>
	<k-section :headline="upgrade.headline" :link="upgrade.link">
		<issues :issues="upgrade.issues" />
	</k-section>
</template>

<script>
import Issues from "./SystemIssues.vue";

/**
 * @internal
 * @since 5.7.0
 */
export default {
	components: {
		Issues
	},
	props: {
		upgrade: Object
	}
};
</script>
