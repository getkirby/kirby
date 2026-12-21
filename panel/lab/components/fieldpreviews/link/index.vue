<template>
	<k-lab-examples>
		<k-lab-example label="URL">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview value="https://getkirby.com" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example label="Email">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview value="mailto:mail@getkirby.com" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example label="Tel">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview value="tel:+4912345678" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example v-if="page" label="Page">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview :value="page" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example v-if="file" label="File">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview :value="file" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example v-if="overflow.page" label="Page with overflow">
			<k-lab-table-cell style="max-width: 20rem">
				<!-- @code -->
				<k-link-field-preview :value="overflow.page" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example v-if="overflow.file" label="File with overflow">
			<k-lab-table-cell style="max-width: 20rem">
				<!-- @code -->
				<k-link-field-preview :value="overflow.file" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example label="Missing page">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview value="page://doesnotexist" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example label="Anchor">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview value="#anchor" />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example label="Empty">
			<k-lab-table-cell>
				<!-- @code -->
				<k-link-field-preview />
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>

		<k-lab-example label="URL with overflow">
			<k-lab-table-cell style="max-width: 20rem">
				<!-- @code -->
				<k-link-field-preview
					value="https://getkirby.com/this-is-a-super-long-link-lahsdjkahskdjahskjdhaksjdhkajshdkashdjashdkahjsdkjahsdkjashdkjahskdjhaksjhdkashjdkahjsdajshkdhjahjkd"
				/>
				<!-- @code-end -->
			</k-lab-table-cell>
		</k-lab-example>
	</k-lab-examples>
</template>

<script>
export default {
	props: {
		file: String,
		overflow: {
			type: Object,
			default: () => ({})
		},
		page: String
	}
};
</script>
