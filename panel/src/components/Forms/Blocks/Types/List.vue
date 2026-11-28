<template>
	<k-input
		ref="input"
		:disabled="disabled"
		:keys="keys"
		:marks="marks"
		:value="content.text"
		class="k-block-type-list-input"
		type="list"
		@input="update({ text: $event })"
	/>
</template>

<script>
import Block from "./Default.vue";

/**
 * @displayName BlockTypeList
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	extends: Block,
	emits: ["open", "split", "update"],
	computed: {
		isSplitable() {
			return (
				this.content.text.length > 0 &&
				this.input().isCursorAtStart === false &&
				this.input().isCursorAtEnd === false
			);
		},
		keys() {
			return {
				"Mod-Enter": this.split
			};
		},
		marks() {
			return this.field("text", {}).marks;
		}
	},
	methods: {
		focus() {
			this.$refs.input.focus();
		},
		input() {
			return this.$refs.input.$refs.input.$refs.input;
		},
		merge(blocks) {
			const html = blocks.map((block) => block.content.text).join("");
			const dom = new DOMParser().parseFromString(html, "text/html");
			const [list, ...others] = dom.body.children;

			// the input only holds a single list, so the items
			// of all blocks move into the list of the first block
			for (const other of others) {
				list.append(...other.children);
			}

			this.update({ text: list?.outerHTML ?? "" });
		},
		split() {
			const contents = this.input().getSplitContent?.();

			if (contents) {
				// drop the empty items at the cut,
				// the second list starts counting at 1 again
				this.$emit("split", [
					{ text: contents[0].replace(/<li><p><\/p><\/li>(<\/[ou]l>)$/, "$1") },
					{
						text: contents[1].replace(
							/^<([ou]l)[^>]*>(<li><p><\/p><\/li>)?/,
							"<$1>"
						)
					}
				]);
			}
		}
	}
};
</script>

<style>
.k-block-type-list-input {
	--input-color-back: transparent;
	--input-color-border: none;
	--input-outline-focus: none;
}
</style>
