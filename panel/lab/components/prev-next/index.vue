<template>
	<k-lab-examples>
		<k-lab-example label="Default">
			<k-prev-next :prev="prev" :next="next" />
		</k-lab-example>

		<k-lab-example label="First item">
			<k-prev-next :prev="false" :next="next" />
		</k-lab-example>

		<k-lab-example label="Last item">
			<k-prev-next :prev="prev" :next="false" />
		</k-lab-example>
	</k-lab-examples>
</template>

<script>
export default {
	computed: {
		next() {
			return { link: "/lab", title: "Next" };
		},
		prev() {
			return { link: "/lab", title: "Previous" };
		}
	}
};
</script>
