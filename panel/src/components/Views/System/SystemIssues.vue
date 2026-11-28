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
 * @internal
 * @since 5.7.0
 */
export default {
	props: {
		issues: Array
	}
};
</script>
