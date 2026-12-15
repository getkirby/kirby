<template>
	<k-button @click="copy" />
</template>

<script>
/**
 * Copies the system info as JSON
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 * @internal
 */
export default {
	props: {
		value: Object
	},
	methods: {
		copy() {
			this.$helper.clipboard.write(JSON.stringify(this.value, null, 2));
			this.$panel.notification.success({
				message: this.$t("system.info.copied")
			});
		}
	}
};
</script>
