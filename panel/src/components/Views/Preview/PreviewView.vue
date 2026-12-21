<template>
	<k-panel class="k-panel-inside k-preview-view">
		<header class="k-preview-view-header">
			<k-button-group>
				<k-button
					:responsive="true"
					:title="$t('back')"
					icon="angle-left"
					size="sm"
					variant="filled"
					@click="exit"
				/>
				<k-button
					class="k-preview-view-title"
					:icon="$panel.isLoading ? 'loader' : 'title'"
					:dropdown="true"
					@click="$refs.tree.toggle()"
				>
					{{ title }}
				</k-button>
				<k-dropdown ref="tree" theme="dark" class="k-preview-view-tree">
					<k-page-tree :current="id" @click.stop @select="onTreeNavigate" />
				</k-dropdown>
			</k-button-group>

			<k-preview-sizes
				v-if="!isRemote && !$panel.isNarrow"
				:current="size"
				:sizes="sizes"
				@change="onSize"
			/>

			<k-button-group>
				<k-button
					v-if="mode === 'compare'"
					:aria-checked="isScrollSyncing"
					:theme="isScrollSyncing ? 'info-icon' : 'passive'"
					:title="$t('preview.browser.scroll')"
					icon="scroll-to-bottom"
					role="switch"
					size="sm"
					variant="filled"
					class="k-preview-scroll-sync"
					@click="onScrollSyncing"
				/>

				<k-view-buttons :buttons="buttons" />
			</k-button-group>
		</header>

		<main :data-mode="mode" :style="gridStyles" class="k-preview-view-grid">
			<k-split
				v-if="mode === 'form'"
				v-bind="split"
				:label="$t('preview')"
				:style="gridStyles"
				class="k-preview-view-split"
				@change="onSplit"
			>
				<template #start>
					<k-preview-browser
						v-if="!isRemote"
						ref="browser"
						v-bind="browser('form')"
						:open="$panel.view.path + '/remote'"
						@fit="onSplit(100)"
						@navigate="onBrowserNavigate"
						@open="onRemote"
						@pin="togglePin"
					/>
				</template>
				<template #end>
					<k-preview-form
						v-bind="controls"
						:api="api"
						:blueprint="blueprint"
						:content="content"
						:diff="diff"
						:lock="lock"
						:tabs="tabs"
						:tab="tab"
						@discard="onDiscard"
						@input="onInput"
						@navigate="onViewNavigate"
						@submit="onSubmit"
					/>
				</template>
			</k-split>

			<template v-else-if="mode === 'compare'">
				<k-preview-browser
					ref="latest"
					v-bind="browser('latest')"
					@discard="onDiscard"
					@navigate="onBrowserNavigate"
					@scroll="onScroll('latest', 'changes')"
					@submit="onSubmit"
				/>
				<k-preview-browser
					ref="changes"
					v-bind="browser('changes')"
					@discard="onDiscard"
					@navigate="onBrowserNavigate"
					@scroll="onScroll('changes', 'latest')"
					@submit="onSubmit"
				/>
			</template>

			<k-preview-browser
				v-else
				:ref="mode"
				v-bind="browser(mode)"
				@discard="onDiscard"
				@navigate="onBrowserNavigate"
				@submit="onSubmit"
			/>
		</main>

		<k-panel-notifications />
	</k-panel>
</template>

<script>
import ModelView from "@/components/Views/ModelView.vue";

/**
 * Events after which the browsers show changed content
 */
const changes = [
	"content.save",
	"content.discard",
	"content.publish",
	"model.update",
	"page.changeTitle",
	"page.sort",
	"file.sort"
];

function page(src) {
	const url = new URL(src, window.location.origin);
	url.searchParams.delete("_preview");
	url.searchParams.delete("_token");
	url.searchParams.delete("_version");
	return url.toString();
}

export const Preview = {
	inheritAttrs: false,
	props: {
		id: String,
		mode: String,
		sizes: {
			type: Object,
			default: () => ({
				responsive: {
					icon: "expand-horizontal",
					label: window.panel.t("preview.size.responsive"),
					width: "100%"
				},
				small: {
					icon: "mobile",
					label: window.panel.t("preview.size.small"),
					width: "390px"
				},
				medium: {
					icon: "tablet",
					label: window.panel.t("preview.size.medium"),
					width: "820px"
				},
				large: {
					icon: "display",
					label: window.panel.t("preview.size.large"),
					width: "1440px"
				}
			})
		},
		src: Object
	},
	data() {
		const size = localStorage.getItem("kirby$preview$size");
		const keys = Object.keys(this.sizes);
		const fallback =
			keys.find((key) => this.pixels(this.sizes[key].width) === null) ??
			keys.at(-1);

		return {
			channel: null,
			isAnimating: false,
			isPinned: false,
			size: this.sizes[size] !== undefined ? size : fallback
		};
	},
	computed: {
		gridStyles() {
			return {
				"--size": this.sizes[this.size].width,
				transition:
					this.isAnimating === true ? "grid-template-columns 0.12s ease" : null
			};
		},
		/**
		 * Width to render the site at in the browsers,
		 * if the selected size has a fixed one
		 * @since 6.1.0
		 */
		viewport() {
			return this.pixels(this.sizes[this.size].width);
		}
	},
	mounted() {
		this.$events.on("keydown.esc", this.exit);
	},
	unmounted() {
		this.$events.off("keydown.esc", this.exit);
	},
	methods: {
		/**
		 * Send message across tabs
		 */
		announce(action, data) {
			this.channel?.postMessage({ on: action, ...data });
		},
		/**
		 * Opens the channel across tabs and passes
		 * each message to the handler for its action
		 * @since 6.1.0
		 */
		connect(handlers) {
			this.channel = new BroadcastChannel("preview$" + this.id);
			this.channel.addEventListener("message", (event) =>
				handlers[event.data.on]?.(event.data)
			);
		},
		/**
		 * Reload all browsers to reflect updated content
		 */
		onChanges() {
			this.$refs.browser?.reload();
			this.$refs.latest?.reload();
			this.$refs.changes?.reload();
		},
		/**
		 * Reloads the view or just the browser src
		 * triggered by navigation in the browser
		 */
		onBrowserNavigate({ browser = null, view = null }) {
			this.$panel.view.reload({ query: { browser, view } });
		},
		/**
		 * Sets a view size and remembers it in localStorage
		 */
		onSize(size) {
			this.isAnimating = true;
			this.size = size;
			setTimeout(() => (this.isAnimating = false), 150);
			localStorage.setItem("kirby$preview$size", size);
		},
		/**
		 * Opens the right preview view for the page tree dropdown
		 * @param {Object} item Page from the tree
		 * @param {boolean} force Reopens the current page too
		 */
		onTreeNavigate(item, force = false) {
			if (item.id === this.id && force === false) {
				return;
			}

			this.$refs.tree?.close();

			if (item.id === "/") {
				return this.onViewNavigate("site/preview/" + this.mode);
			}

			const url = this.$api.pages.url(item.id, "preview/" + this.mode);
			this.onViewNavigate(url);
		},
		/**
		 * Opens a new preview view
		 */
		async onViewNavigate(url) {
			// a pinned form browser stays on its page,
			// also when the new view reloads it later
			const isPinned = this.mode === "form" && this.isPinned === true;
			const browser = isPinned === true ? page(this.src.changes) : null;
			await this.$panel.view.open(url, { query: { browser } });
		},
		/**
		 * Returns the width of a size in pixels,
		 * if the size has a fixed one
		 * @since 6.1.0
		 */
		pixels(width) {
			return /px$/.test(width) === true ? parseFloat(width) : null;
		},
		/**
		 * Reloads the preview view for the current ID
		 * but preserves the tab selection
		 */
		reload() {
			let url = this.$panel.view.path;
			const query = new URLSearchParams(window.location.search);

			if (query.has("tab") === true) {
				url += "?tab=" + query.get("tab");
			}

			this.$panel.view.open(url);
		},
		togglePin() {
			this.isPinned = !this.isPinned;

			if (this.isPinned === false) {
				this.reload();
			}
		}
	}
};

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	extends: ModelView,
	mixins: [Preview],
	props: {
		back: String,
		title: String
	},
	data() {
		const stacked = parseFloat(localStorage.getItem("kirby$preview$stacked"));

		return {
			isRemote: false,
			isScrollSyncing: localStorage.getItem("kirby$preview$scroll") !== "false",
			shares: JSON.parse(localStorage.getItem("kirby$preview$shares")) ?? {},
			stacked: stacked >= 0 ? stacked : null
		};
	},
	computed: {
		/**
		 * Props of the form controls in the form and the browsers
		 * @since 6.1.0
		 */
		controls() {
			return {
				editor: this.editor,
				hasDiff: this.hasDiff,
				isLocked: this.isLocked,
				isProcessing: this.isSaving,
				modified: this.modified
			};
		},
		/**
		 * Props of the split: the browser's share next to the form
		 * as moved for the selected size, else a fixed size fits
		 * the browser; below 60rem, its share above the form
		 * @since 6.1.0
		 */
		split() {
			if (this.$panel.isNarrow === true) {
				return { axis: "block", min: "10rem", value: this.stacked ?? 50 };
			}

			return {
				axis: "inline",
				max: "var(--preview-width)",
				min: "20rem",
				value: this.shares[this.size] ?? (this.viewport !== null ? 100 : 68)
			};
		},
		/**
		 * Width to render the site at in the browsers,
		 * if the selected size has a fixed one
		 * @since 6.1.0
		 */
		viewport() {
			// the sizes only apply where the browsers sit side by side
			return this.$panel.isNarrow === true
				? null
				: Preview.computed.viewport.call(this);
		}
	},
	watch: {
		mode() {
			this.announce("remote:exit");
		}
	},
	mounted() {
		for (const event of changes) {
			this.$events.on(event, this.onChanges);
		}
	},
	unmounted() {
		for (const event of changes) {
			this.$events.off(event, this.onChanges);
		}

		this.announce("remote:exit");
		this.disconnect();
	},
	methods: {
		/**
		 * Props of the browser for the mode
		 * @since 6.1.0
		 */
		browser(mode) {
			const src = mode === "form" ? "changes" : mode;

			return {
				...this.controls,
				isFitted: mode !== "form" || this.split.value === 100,
				isPinned: this.isPinned,
				label: this.$t("version." + src),
				open: this.src[src],
				size: this.$panel.isNarrow === true ? null : this.sizes[this.size],
				src: this.src[src],
				viewport: this.viewport,
				mode
			};
		},
		/**
		 * @deprecated 6.1.0 Use `browser()` instead
		 */
		browserProps(mode) {
			return this.browser(mode);
		},
		/**
		 * Closes the channel to the remote preview
		 * @since 6.1.0
		 */
		disconnect() {
			this.channel?.close();
			this.channel = null;
			this.isRemote = false;
		},
		/**
		 * Closes the preview view to the corresponding page/site view
		 */
		exit() {
			if (this.$panel.overlays().length > 0) {
				return;
			}

			this.$panel.view.open(this.link);
		},
		onBeforeUnload(e) {
			ModelView.methods.onBeforeUnload.call(this, e);
			this.announce("remote:exit");
		},
		onChanges() {
			Preview.methods.onChanges.call(this);
			this.announce("host:changes");
		},
		onRemote() {
			this.isRemote = true;
			this.connect({
				"remote:browser": this.onBrowserNavigate,
				"remote:exit": this.disconnect,
				"remote:reload": this.reload
			});
		},
		onScroll(source, target) {
			if (this.isScrollSyncing) {
				const scrollY = this.$refs[source]?.window?.scrollY ?? 0;
				this.$refs[target]?.scrollTo(scrollY);
			}
		},
		onScrollSyncing() {
			this.isScrollSyncing = !this.isScrollSyncing;
			localStorage.setItem("kirby$preview$scroll", this.isScrollSyncing);
		},
		/**
		 * Remembers the browser's share next to the form for
		 * the selected size, or above the form below 60rem
		 * @since 6.1.0
		 */
		onSplit(split) {
			if (this.$panel.isNarrow === true) {
				this.stacked = split;
				localStorage.setItem("kirby$preview$stacked", split);
				return;
			}

			this.shares[this.size] = split;
			localStorage.setItem("kirby$preview$shares", JSON.stringify(this.shares));
		},
		onViewNavigate(url) {
			this.announce("host:view", { url });
			return Preview.methods.onViewNavigate.call(this, url);
		}
	}
};
</script>

<style>
.k-preview-view {
	position: fixed;
	inset: 0;
	height: 100%;
	display: grid;
	grid-template-rows: auto 1fr;
}
.k-preview-view-header {
	container-type: inline-size;
	display: grid;
	grid-template-columns: 1fr auto 1fr;
	gap: var(--spacing-2);
	align-items: center;
	padding: var(--spacing-3);
}
.k-preview-view-header > * {
	justify-self: center;
}
.k-preview-view-header > :first-child {
	justify-self: start;
}
.k-preview-view-header > :last-child {
	justify-self: end;
}
.k-preview-headline {
	display: flex;
	align-items: center;
	gap: var(--spacing-1);
	font-weight: var(--font-normal);
	padding-inline: var(--spacing-1);
}
.k-preview-view-tree {
	--tree-branch-color-back: transparent;
	--tree-branch-hover-color-back: var(--color-gray-800);
	--tree-branch-selected-color-back: var(--color-blue-800);

	width: 20rem;
}

.k-preview-view-grid {
	display: grid;
	grid-template-columns: 1fr;
	padding: 0 var(--spacing-3) var(--spacing-3);
	gap: var(--spacing-3);
	max-height: calc(100vh - 3.5rem);

	--preview-width: calc(var(--size) + 2px);
}

@media screen and (width < 60rem) {
	.k-preview-view-grid[data-mode="compare"] {
		grid-template-rows: 1fr 1fr;
	}

	.k-preview-view-header {
		grid-template-columns: auto auto;
	}
}

@media screen and (width >= 60rem) {
	.k-preview-view-grid:not([data-mode="form"]) {
		grid-template-columns: min(var(--preview-width), 100%);
		justify-content: space-around;
	}

	.k-preview-view-grid[data-mode="compare"] {
		grid-template-columns:
			min(var(--preview-width), calc(50% - var(--spacing-3) / 2))
			min(var(--preview-width), calc(50% - var(--spacing-3) / 2));
	}
}

/** Shared styling for form controls inside preview form and preview browser */
.k-preview-view .k-form-controls-button {
	font-size: var(--text-xs);
	--button-rounded: 3px;
	--icon-size: 1rem;
}
</style>
