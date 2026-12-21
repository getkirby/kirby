<template>
	<div class="k-preview-form" @click.capture="onClick">
		<header class="k-preview-form-header">
			<k-model-tabs
				:diff="diff"
				:tab="tab.name"
				:tabs="tabsWithPreviewLinks"
				class="k-drawer-tabs"
			/>

			<k-form-controls
				:editor="editor"
				:has-diff="hasDiff"
				:is-locked="isLocked"
				:is-processing="isProcessing"
				:modified="modified"
				size="xs"
				@discard="$emit('discard', $event)"
				@submit="$emit('submit', $event)"
			/>
		</header>

		<div class="k-preview-form-body">
			<k-model-form
				:api="api"
				:columns="tab.columns"
				:content="content"
				:diff="diff"
				:empty="
					$panel.config.debug
						? $panel.html($t('page.blueprint', { blueprint: $esc(blueprint) }))
						: null
				"
				:lock="lock"
				@input="$emit('input', $event)"
				@submit="$emit('submit', $event)"
			/>
		</div>
	</div>
</template>

<script>
import { props as FormControls } from "@/components/Forms/FormControls.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [FormControls],
	props: {
		api: String,
		blueprint: String,
		content: Object,
		diff: Object,
		tab: Object,
		tabs: Array,
		lock: [Boolean, Object]
	},
	emits: ["discard", "input", "navigate", "submit"],
	computed: {
		tabsWithPreviewLinks() {
			const query = new URLSearchParams(window.location.search);

			return this.tabs.map((tab) => {
				query.set("tab", tab.name);

				return {
					...tab,
					link: this.$panel.view.path + "?" + query.toString()
				};
			});
		}
	},
	methods: {
		/**
		 * Overwrites all links to page views in the field
		 * to open the corresponding page preview view instead
		 *
		 * @deprecated 6.1.0 Links to page views are handled by `onClick()`
		 */
		fixLinks(element) {
			const links = element.$el.querySelectorAll(".k-item-title > .k-link");
			for (const link of links) {
				const url = link.__vue__.to;

				if (url?.match(/^\/pages\/[^/]+$/)) {
					link.__vue__.onClick = (e) => {
						e.preventDefault();
						this.$emit("navigate", url + "/preview/form");
					};
				}
			}
		},
		/**
		 * Opens the preview form instead of the page view
		 * for links to pages in the field items
		 */
		onClick(event) {
			// keep opening links in a new tab or window
			if (
				event.altKey === true ||
				event.ctrlKey === true ||
				event.metaKey === true ||
				event.shiftKey === true
			) {
				return;
			}

			const link = event.target.closest(".k-item-title > a.k-link");
			const base = this.$helper.url.base().href;

			if (link?.href.startsWith(base) !== true) {
				return;
			}

			// the Panel path of the link, e.g. `/pages/a`
			const path = "/" + link.href.slice(base.length);

			// a prevented click keeps k-link from routing
			if (/^\/pages\/[^/]+$/.test(path) === true) {
				event.preventDefault();
				this.$emit("navigate", path + "/preview/form");
			}
		}
	}
};
</script>

<style>
.k-preview-form {
	border: 1px solid var(--color-border);
	border-radius: var(--rounded-lg);
	overflow: hidden;
	container-type: inline-size;
}
.k-preview-form-header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: var(--spacing-6);
	background: light-dark(var(--color-gray-150), var(--input-color-back));
	height: var(--input-height);
	border-bottom: 1px solid var(--color-border);
}

.k-preview-form-header .k-form-controls {
	flex-shrink: 0;
	margin-inline-start: auto;
}

.k-preview-form-header .k-tabs {
	flex-grow: 1;
	margin-bottom: 0;
	justify-content: start;
}
.k-preview-form-header .k-tabs .k-tabs-button[aria-current="true"]::after {
	bottom: -1px;
}
.k-preview-form-header .k-tabs-button .k-button-badge {
	top: 6px;
	font-size: 0.5rem;
}

.k-preview-form-header .k-form-controls {
	margin-inline-end: var(--button-padding);
}

.k-preview-form-body {
	padding: var(--spacing-6) var(--spacing-6) var(--spacing-12);
	overflow-y: auto;
	height: calc(100% - var(--input-height));
}
/* Firefox focuses the scroll container, the card would clip an outer ring */
.k-preview-form-body:focus-visible {
	outline-offset: -2px;
}
</style>
