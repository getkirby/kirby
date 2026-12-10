<template>
	<k-items
		:items="
			issues.map((issue) => ({
				theme: 'negative',
				image: {
					back: 'light-dark(var(--theme-color-200), var(--theme-color-900))',
					icon: issue.icon ?? 'alert',
					color: 'var(--theme-color-icon)'
				},
				target: '_blank',
				...issue
			}))
		"
	/>
</template>

<script>
/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.7.0
 * @internal
 */
export default {
	props: {
		issues: Array
	}
};
</script>
