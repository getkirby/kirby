<template>
	<component
		:is="scrollable ? 'k-scrollable' : 'ul'"
		v-bind="scrollable ? { element: 'ul' } : {}"
		:class="['k-tree', $options.name, $attrs.class]"
		:style="[{ '--tree-level': level }, $attrs.style]"
	>
		<li
			v-for="item in state"
			:key="item.value"
			:aria-expanded="item.open"
			:aria-current="isItem(item, current)"
		>
			<p class="k-tree-branch">
				<button
					:disabled="!item.hasChildren"
					class="k-tree-toggle"
					type="button"
					@click="toggle(item)"
				>
					<k-icon :type="arrow(item)" />
				</button>
				<button
					:disabled="item.disabled"
					class="k-tree-folder"
					type="button"
					@click="select(item)"
					@dblclick="toggle(item)"
				>
					<k-icon-frame :icon="item.icon ?? 'folder'" />
					<span class="k-tree-folder-label">{{ item.label }}</span>
				</button>
			</p>
			<template v-if="item.hasChildren && item.open">
				<component
					:is="$options.name"
					:ref="item.value"
					v-bind="$props"
					:items="item.children"
					:level="level + 1"
					:parent="item"
					:scrollable="false"
					@close="$emit('close', $event)"
					@more="$emit('more', $event)"
					@open="$emit('open', $event)"
					@select="$emit('select', $event)"
					@toggle="$emit('toggle', $event)"
				/>
			</template>
		</li>
		<li v-if="remaining(owner) > 0" class="k-tree-more">
			<k-button
				:disabled="owner.loading === true"
				:text="$t('tree.more', { count: remaining(owner) })"
				size="xs"
				variant="dimmed"
				@click="more(owner)"
			/>
		</li>
	</component>
</template>

<script>
/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default {
	name: "k-tree",
	inheritAttrs: false,
	props: {
		current: {
			type: String
		},
		items: {
			type: [Array, Object]
		},
		level: {
			default: 0,
			type: Number
		},
		/**
		 * Item whose children the tree lists
		 * @since 7.0.0
		 */
		parent: {
			type: Object
		},
		scrollable: {
			type: Boolean
		}
	},
	emits: ["close", "more", "open", "select", "toggle"],
	data() {
		return {
			owner: this.parent,
			state: this.items
		};
	},
	methods: {
		arrow(item) {
			if (item.loading === true) {
				return "loader";
			}

			return item.open ? "angle-down" : "angle-right";
		},
		close(item) {
			item.open = false;
			this.$emit("close", item);
		},
		isItem(item, target) {
			return item.value === target;
		},
		/**
		 * Asks for more children of the item
		 * @since 7.0.0
		 */
		more(item) {
			this.$emit("more", item);
		},
		open(item) {
			item.open = true;
			this.$emit("open", item);
		},
		/**
		 * Returns the number of the item's children left to load
		 * @since 7.0.0
		 */
		remaining(item) {
			if (!item?.pagination) {
				return 0;
			}

			return item.pagination.total - item.children.length;
		},
		select(item) {
			this.$emit("select", item);
		},
		toggle(item) {
			this.$emit("toggle", item);

			if (item.open === true) {
				this.close(item);
			} else {
				this.open(item);
			}
		}
	}
};
</script>

<style>
:root {
	--tree-color-back: var(--panel-color-back);
	--tree-indentation: 0.6rem;
	--tree-level: 0;

	--tree-branch-color-back: var(--tree-color-back);
	--tree-branch-color-text: var(--color-text-dimmed);
	--tree-branch-hover-color-back: var(--browser-item-hover-color-back);
	--tree-branch-hover-color-text: var(--browser-item-hover-color-text);
	--tree-branch-selected-color-back: var(--browser-item-selected-color-back);
	--tree-branch-selected-color-text: var(--browser-item-selected-color-text);
}

.k-tree-branch {
	display: flex;
	align-items: center;
	padding-inline-start: calc(var(--tree-level) * var(--tree-indentation));
	margin-bottom: 1px;
	background: var(--tree-branch-color-back);
}
.k-tree-branch:has(+ .k-tree) {
	inset-block-start: calc(var(--tree-level) * 1.5rem);
	z-index: calc(100 - var(--tree-level));
}
.k-tree-branch:is(:hover, :has(:focus-visible)),
li[aria-current="true"] > .k-tree-branch {
	color: var(--tree-branch-hover-color-text);
	background: var(--tree-branch-hover-color-back);
	border-radius: var(--rounded);
}
li[aria-current="true"] > .k-tree-branch {
	background: var(--tree-branch-selected-color-back);
}
.k-tree-toggle {
	--icon-size: 12px;
	width: 1rem;
	aspect-ratio: 1/1;
	display: grid;
	place-items: center;
	padding: 0;
	border-radius: var(--rounded-sm);
	margin-inline-start: 0.25rem;
	flex-shrink: 0;
}
.k-tree-toggle:is(:hover, :focus-visible) {
	background: rgba(0, 0, 0, 0.075);
}
.k-tree-toggle[disabled] {
	visibility: hidden;
}
.k-tree-folder {
	display: flex;
	height: var(--height-sm);
	border-radius: var(--rounded-sm);
	padding-inline: 0.25rem;
	width: 100%;
	align-items: center;
	gap: 0.325rem;
	min-width: 3rem;
	line-height: 1.25;
	font-size: var(--text-sm);
}

/* aligns with the folder labels next to the toggles and icons */
.k-tree-more {
	padding-inline-start: calc(
		var(--tree-level) * var(--tree-indentation) + 1.25rem + var(--icon-size) +
			0.325rem
	);
}
.k-tree-more .k-button {
	--button-align: start;
	--button-padding: 0.25rem;
	--button-width: 100%;
	font-size: var(--text-xs);
}

@container (max-width: 15rem) {
	.k-tree {
		--tree-indentation: 0.375rem;
	}
	.k-tree-folder {
		padding-inline: 0.125rem;
	}
	.k-tree-folder .k-icon {
		display: none;
	}
	.k-tree-more {
		padding-inline-start: calc(
			var(--tree-level) * var(--tree-indentation) + 1.25rem + 0.325rem
		);
	}
	.k-tree-more .k-button {
		--button-padding: 0.125rem;
	}
}
.k-tree-folder > .k-frame {
	flex-shrink: 0;
}
.k-tree-folder-label {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	color: currentColor;
}

.k-tree-folder[disabled] {
	opacity: var(--opacity-disabled);
}
</style>
