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
				>
				</k-button>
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
				v-if="!isRemote"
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

		<main
			ref="grid"
			:data-mode="mode"
			:style="{ ...gridStyles, '--preview-split': split + '%' }"
			class="k-preview-view-grid"
			@resize="onLayout"
		>
			<template v-if="mode === 'form'">
				<k-preview-browser
					v-if="!isRemote"
					ref="browser"
					v-bind="browserProps('form')"
					:open="$panel.view.path + '/remote'"
					@navigate="onBrowserNavigate"
					@open="onRemote"
					@pin="togglePin"
				/>
				<div
					v-if="!isRemote"
					:aria-label="$t('preview.browser.resize')"
					:aria-valuenow="Math.round(share)"
					aria-orientation="vertical"
					class="k-preview-view-resizer"
					role="separator"
					tabindex="0"
					@keydown.left.prevent="onResizeKey(-2)"
					@keydown.right.prevent="onResizeKey(2)"
					@pointerdown="onResize"
				/>

				<k-preview-form
					v-bind="browserProps('form')"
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

			<template v-else-if="mode === 'compare'">
				<k-preview-browser
					ref="latest"
					v-bind="browserProps('latest')"
					@discard="onDiscard"
					@navigate="onBrowserNavigate"
					@scroll="onScroll('latest', 'changes')"
					@submit="onSubmit"
				/>
				<k-preview-browser
					ref="changes"
					v-bind="browserProps('changes')"
					@discard="onDiscard"
					@navigate="onBrowserNavigate"
					@scroll="onScroll('changes', 'latest')"
					@submit="onSubmit"
				/>
			</template>

			<k-preview-browser
				v-else
				:ref="mode"
				v-bind="browserProps(mode)"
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

// the sizes only apply where the browsers sit side by side
const media = matchMedia("(min-width: 60rem)");

// the browser and the form keep at least 20rem each, as in the styles
const minimum = 20;

// only px sizes fix the page's width, others like the
// fluid 100% leave it at the width of the browser
function fixed(width) {
	return /px$/.test(width);
}

export const Preview = {
	inheritAttrs: false,
	props: {
		id: String,
		mode: String,
		sizes: {
			type: Object,
			default: () => ({
				fluid: { icon: "expand-horizontal", width: "100%" },
				small: { icon: "mobile", width: "390px" },
				medium: { icon: "tablet", width: "820px" },
				large: { icon: "display", width: "1440px" }
			})
		},
		src: Object
	},
	data() {
		const size = localStorage.getItem("kirby$preview$size");
		const keys = Object.keys(this.sizes);

		// without a stored choice the first fluid size, else the last one
		const fallback =
			keys.find((key) => fixed(this.sizes[key].width) === false) ?? keys.at(-1);

		return {
			channel: null,
			isAnimating: false,
			isPinned: false,
			isWide: media.matches,
			size: size && this.sizes[size] ? size : fallback
		};
	},
	computed: {
		gridStyles() {
			return {
				"--size": this.sizes[this.size].width,
				[this.isAnimating ? "transition" : null]:
					"grid-template-columns 0.12s ease"
			};
		},
		viewport() {
			const width = this.sizes[this.size].width;
			return this.isWide && fixed(width) ? width : null;
		}
	},
	mounted() {
		this.$events.on("keydown.esc", this.exit);
		media.addEventListener("change", this.onMedia);
	},
	unmounted() {
		this.$events.off("keydown.esc", this.exit);
		media.removeEventListener("change", this.onMedia);
	},
	methods: {
		/**
		 * Send message across tabs
		 */
		announce(action, data) {
			this.channel?.postMessage({ on: action, ...data });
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
		 * Applies the sizes only from 60rem up
		 */
		onMedia(event) {
			this.isWide = event.matches;
		},
		/**
		 * Sets a view size and remembers it in localStorage
		 */
		async onSize(size) {
			this.isAnimating = true;
			this.size = size;
			setTimeout(() => (this.isAnimating = false), 150);
			localStorage.setItem("kirby$preview$size", size);
		},
		/**
		 * Opens the right preview view for the page tree dropdown
		 */
		onTreeNavigate(page, force = false) {
			if (page.id === this.id && force === false) {
				return;
			}

			this.$refs.tree?.close();

			if (page.id === "/") {
				return this.onViewNavigate("site/preview/" + this.mode);
			}

			const url = this.$api.pages.url(page.id, "preview/" + this.mode);
			this.onViewNavigate(url);
		},
		/**
		 * Opens a new preview view
		 */
		async onViewNavigate(url) {
			// when the view changes via a link in the preview form (e.g. a field),
			// store the current browser src and scroll position, open the view
			// then offer the browser to restore src and scroll position
			// (which the browser will decide based on whether it's pinned or not)
			const browser = this.$refs.browser?.store();
			await this.$panel.view.open(url);
			this.$refs.browser?.restore(browser);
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

			// when unpinning, reset the iframe to match the preview view
			if (!this.isPinned) {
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
		const split = parseFloat(localStorage.getItem("kirby$preview$split"));

		return {
			isRemote: false,
			// syncs unless turned off before
			isScrollSyncing: localStorage.getItem("kirby$preview$scroll") !== "false",
			// the grid's content width and the shares that fit, see onLayout()
			layout: { max: 100, min: 0, width: 0 },
			split: split > 0 ? split : 68
		};
	},
	computed: {
		/**
		 * The browser's share as shown, a share stored
		 * in a wider window may not fit this one
		 */
		share() {
			const { max, min, width } = this.layout;

			// the browser doesn't grow past the selected size either
			const size = (parseInt(this.viewport) / width) * 100 || 100;

			return Math.min(Math.max(this.split, min), max, size);
		}
	},
	watch: {
		mode() {
			this.announce("remote:exit");
		}
	},
	mounted() {
		this.$panel.observers.resize.observe(this.$refs.grid);
		this.$events.on("content.save", this.onChanges);
		this.$events.on("content.discard", this.onChanges);
		this.$events.on("content.publish", this.onChanges);
		this.$events.on("model.update", this.onChanges);
		this.$events.on("page.changeTitle", this.onChanges);
		this.$events.on("page.sort", this.onChanges);
		this.$events.on("file.sort", this.onChanges);
	},
	beforeUnmount() {
		this.$panel.observers.resize.unobserve(this.$refs.grid);
	},
	unmounted() {
		this.$events.off("content.save", this.onChanges);
		this.$events.off("content.discard", this.onChanges);
		this.$events.off("content.publish", this.onChanges);
		this.$events.off("model.update", this.onChanges);
		this.$events.off("page.changeTitle", this.onChanges);
		this.$events.off("page.sort", this.onChanges);
		this.$events.off("file.sort", this.onChanges);

		// the remote preview cannot follow without this view
		this.announce("remote:exit");
		this.channel?.close();
		this.channel = null;
	},
	methods: {
		browserProps(mode) {
			const src = mode === "form" ? "changes" : mode;

			return {
				editor: this.editor,
				hasDiff: this.hasDiff,
				isLocked: this.isLocked,
				isPinned: this.isPinned,
				isProcessing: this.isSaving,
				label: this.$t("version." + src),
				modified: this.modified,
				open: this.src[src],
				src: this.src[src],
				viewport: this.viewport,
				mode
			};
		},
		/**
		 * Closes the preview view to the corresponding page/site view
		 */
		exit() {
			// ignore if dialogs/drawers are still open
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
		/**
		 * Keeps the grid's content width and the range
		 * of shares that fit browser and form
		 */
		onLayout(event) {
			const grid = getComputedStyle(this.$refs.grid);
			const root = getComputedStyle(document.documentElement);
			const width = event.detail.width;
			const min = ((minimum * parseFloat(root.fontSize)) / width) * 100;
			const gap = (parseFloat(grid.columnGap) / width) * 100;

			this.layout = { max: 100 - min - gap, min, width };
		},
		onRemote() {
			this.isRemote = true;
			this.channel = new BroadcastChannel("preview$" + this.id);

			this.channel.addEventListener("message", (event) => {
				if (event.data.on === "remote:exit") {
					this.channel.close();
					this.channel = null;
					this.isRemote = false;
					return;
				}
				if (event.data.on === "remote:browser") {
					return this.onBrowserNavigate(event.data);
				}
				if (event.data.on === "remote:reload") {
					return this.reload();
				}
			});
		},
		/**
		 * Drags the edge between browser and form
		 */
		onResize(event) {
			const handle = event.currentTarget;
			const { width } = this.layout;
			const start = this.$refs.browser.$el.offsetWidth;
			const x = event.clientX;
			const rtl = this.$panel.direction === "rtl";

			const move = (event) => {
				const delta = rtl ? x - event.clientX : event.clientX - x;
				this.resize(((start + delta) / width) * 100);
			};

			handle.setPointerCapture(event.pointerId);
			handle.addEventListener("pointermove", move);
			handle.addEventListener(
				"lostpointercapture",
				() => handle.removeEventListener("pointermove", move),
				{ once: true }
			);
		},
		/**
		 * Moves the edge between browser and form by arrow key
		 */
		onResizeKey(step) {
			this.resize(
				this.share + (this.$panel.direction === "rtl" ? -step : step)
			);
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
		async onViewNavigate(url) {
			Preview.methods.onViewNavigate.call(this, url);
			this.announce("host:view", { url });
		},
		/**
		 * Sets the share of the browser next to the form and remembers it
		 */
		resize(split) {
			const { max, min } = this.layout;
			this.split = Math.min(Math.max(split, min), max);
			localStorage.setItem("kirby$preview$split", this.split);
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
	position: relative;

	--preview-width: calc(var(--size) + 2px);
}

/* fills the gap after the browser column */
.k-preview-view-resizer {
	position: absolute;
	grid-area: 1 / 1 / 2 / 2;
	inset-block: 0;
	inset-inline-end: calc(var(--spacing-3) * -1);
	width: var(--spacing-3);
	cursor: col-resize;
	touch-action: none;
}
.k-preview-view-resizer::after {
	content: "";
	position: absolute;
	inset: 0;
	margin: auto;
	width: 4px;
	height: 2rem;
	border-radius: var(--rounded);
	background: var(--color-gray-400);
	opacity: 0;
	transition: opacity 0.15s;
}
.k-preview-view-grid:hover .k-preview-view-resizer::after {
	opacity: 1;
}
.k-preview-view-resizer:is(:hover, :active, :focus-visible)::after {
	background: var(--color-focus);
	opacity: 1;
}
/* the ring around the pill fits into the gap */
.k-preview-view-resizer:focus-visible {
	outline: 0;
}
.k-preview-view-resizer:focus-visible::after {
	outline: var(--outline);
	outline-offset: 2px;
}
/* keeps the iframes from taking over the pointer while dragging */
.k-preview-view-grid:has(.k-preview-view-resizer:active) {
	cursor: col-resize;
	user-select: none;
}
.k-preview-view-grid:has(.k-preview-view-resizer:active) iframe {
	pointer-events: none;
}

@media screen and (max-width: 60rem) {
	.k-preview-view-grid:where(
		[data-mode="compare"],
		[data-mode="form"]:has(.k-preview-browser)
	) {
		grid-template-rows: 1fr 1fr;
	}

	.k-preview-view-header {
		grid-template-columns: auto auto;
	}

	.k-preview-sizes,
	.k-preview-view-resizer {
		display: none;
	}
}

@media screen and (min-width: 60rem) {
	.k-preview-view-grid:has(.k-preview-browser) {
		grid-template-columns: min(var(--preview-width), 100%);
		justify-content: space-around;
	}

	.k-preview-view-grid[data-mode="compare"] {
		grid-template-columns:
			min(var(--preview-width), calc(50% - var(--spacing-3) / 2))
			min(var(--preview-width), calc(50% - var(--spacing-3) / 2));
	}

	/* the browser and the form keep at least 20rem each, as in the script */
	.k-preview-view-grid[data-mode="form"]:has(.k-preview-browser) {
		grid-template-columns:
			min(
				var(--preview-width),
				clamp(20rem, var(--preview-split), 100% - 20rem - var(--spacing-3))
			)
			1fr;
	}
}

/** Shared styling for form controls inside preview form and preview browser */
.k-preview-view .k-form-controls-button {
	font-size: var(--text-xs);
	--button-rounded: 3px;
	--icon-size: 1rem;
}
</style>
