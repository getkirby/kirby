<template>
	<k-lab-examples class="k-iframe-examples">
		<k-lab-example label="Default">
			<!-- @code -->
			<k-iframe :src="page" class="k-iframe-demo" title="Lab page" />
			<!-- @code-end -->
		</k-lab-example>

		<k-lab-example label="viewport">
			<k-text>
				<p>
					The page is rendered at the viewport width and scaled down to fit:
					{{ $helper.number.format(scale, { style: "percent" }) }}. Reloading
					keeps the page and its scroll position in place until the new page has
					loaded.
				</p>
			</k-text>
			<k-button-group layout="collapsed">
				<k-button
					v-for="width in [390, 820, 1440]"
					:key="width"
					:current="viewport === width"
					:text="width + 'px'"
					size="sm"
					variant="filled"
					@click="viewport = width"
				/>
				<k-button
					icon="refresh"
					size="sm"
					variant="filled"
					@click="$refs.iframe.reload()"
				/>
			</k-button-group>
			<!-- @code -->
			<k-iframe
				ref="iframe"
				:src="page"
				:style="{ maxWidth: viewport + 'px' }"
				:viewport="viewport"
				class="k-iframe-demo"
				title="Lab page"
				@scale="scale = $event"
			/>
			<!-- @code-end -->
		</k-lab-example>
	</k-lab-examples>
</template>

<script>
export default {
	data() {
		return {
			scale: 1,
			viewport: 1440
		};
	},
	computed: {
		page() {
			return this.$panel.url("lab/page").href;
		}
	}
};
</script>

<style>
.k-iframe-examples .k-lab-example-canvas .k-text,
.k-iframe-examples .k-lab-example-canvas .k-button-group {
	margin-bottom: var(--spacing-3);
	max-width: 40rem;
}
.k-iframe-demo {
	box-sizing: content-box;
	height: 24rem;
	border: 1px solid var(--color-border);
	border-radius: var(--rounded);
}
</style>
