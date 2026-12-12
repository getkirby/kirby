<template>
	<k-lab-examples class="k-split-examples">
		<k-lab-example label="Default">
			<!-- @code -->
			<k-split class="k-split-demo">
				<template #start>
					<k-box theme="purple" text="Start" />
				</template>
				<template #end>
					<k-box theme="purple" text="End" />
				</template>
			</k-split>
			<!-- @code-end -->
		</k-lab-example>

		<k-lab-example label="value, min and max">
			<k-text>
				<p>
					The split keeps both panes at least 10rem and the first pane at most
					30rem wide. Drag the handle or focus it and use the arrow keys, home
					and end. Value: {{ Math.round(value) }}%
				</p>
			</k-text>
			<!-- @code -->
			<k-split
				:value="value"
				class="k-split-demo"
				max="30rem"
				min="10rem"
				@input="value = $event"
			>
				<template #start>
					<k-box theme="purple" text="Start" />
				</template>
				<template #end>
					<k-box theme="purple" text="End" />
				</template>
			</k-split>
			<!-- @code-end -->
		</k-lab-example>

		<k-lab-example label="Empty slot">
			<k-text>
				<p>An empty slot leaves the whole space to the other pane.</p>
			</k-text>
			<k-button
				:text="shown ? 'Hide start' : 'Show start'"
				class="k-split-demo-toggle"
				size="sm"
				variant="filled"
				@click="shown = !shown"
			/>
			<!-- @code -->
			<k-split class="k-split-demo">
				<template #start>
					<k-box v-if="shown" theme="purple" text="Start" />
				</template>
				<template #end>
					<k-box theme="purple" text="End" />
				</template>
			</k-split>
			<!-- @code-end -->
		</k-lab-example>

		<k-lab-example label="axis: block">
			<k-text>
				<p>With the block axis, the split needs a height.</p>
			</k-text>
			<!-- @code -->
			<k-split
				axis="block"
				class="k-split-demo"
				min="3rem"
				style="height: 20rem"
			>
				<template #start>
					<k-box theme="purple" text="Start" />
				</template>
				<template #end>
					<k-box theme="purple" text="End" />
				</template>
			</k-split>
			<!-- @code-end -->
		</k-lab-example>
	</k-lab-examples>
</template>

<script>
export default {
	data() {
		return {
			shown: true,
			value: 30
		};
	}
};
</script>

<style>
.k-split-examples .k-text,
.k-split-demo-toggle {
	margin-bottom: var(--spacing-3);
	max-width: 40rem;
}
.k-split-demo {
	height: 12rem;
}
.k-split-demo .k-box {
	justify-content: center;
}
</style>
