<template>
	<k-notification
		v-if="$panel.notification.context === 'drawer'"
		class="k-drawer-notification"
	/>
</template>

<script>
/**
 * @displayName DrawerNotification
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 * @internal
 */
export default {};
</script>

<style>
.k-notification.k-drawer-notification {
	--button-height: calc(var(--drawer-header-height) - var(--spacing-1));
	--button-width: var(--button-height);
	padding: 0.325rem 1.5rem;
	padding-inline-end: 0.75rem;
}
</style>
