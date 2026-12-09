<template>
	<template v-if="currentType === 'page' || currentType === 'file'">
		<component
			:is="`k-${currentType}s-field-preview`"
			v-if="value"
			:class="$attrs.class"
			:removable="removable"
			:style="$attrs.style"
			:value="[uuid]"
			@remove="$emit('remove', $event)"
		/>
		<slot v-else name="placeholder" />
	</template>
	<div
		v-else
		:class="[
			'k-link-field-preview',
			{ 'k-url-field-preview': isLink },
			$attrs.class
		]"
		:style="$attrs.style"
	>
		<template v-if="isLink">
			<p class="k-text">
				<a :href="value" target="_blank" @click.stop>
					<span>{{ detected.link }}</span>
				</a>
			</p>
		</template>
		<template v-else>
			{{ detected.link }}
		</template>
	</div>
</template>

<script>
import FieldPreview from "@/mixins/forms/fieldPreview.js";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [FieldPreview],
	props: {
		removable: Boolean,
		type: String
	},
	emits: ["remove"],
	computed: {
		currentType() {
			return this.type ?? this.detected.type;
		},
		detected() {
			return this.$helper.link.detect(this.value);
		},
		isLink() {
			return ["url", "email", "tel"].includes(this.currentType);
		},
		uuid() {
			if (this.currentType === "file") {
				return this.$helper.link.getFileUUID(this.value);
			}

			return this.$helper.link.getPageUUID(this.value);
		}
	}
};
</script>

<style>
.k-link-field-preview {
	padding-inline: var(--table-cell-padding);
	min-width: 0;
}
</style>
