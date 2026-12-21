<template>
	<div class="k-preview-browser">
		<header v-if="label" class="k-preview-browser-header">
			<k-headline class="k-preview-headline">
				<k-icon :type="isLoading ? 'loader' : 'git-branch'" />
				{{ label }}
			</k-headline>

			<k-button-group>
				<template v-if="mode === 'changes'">
					<p v-if="hasDiff === false" class="k-preview-browser-message">
						{{ $t("lock.unsaved.empty") }}
					</p>
					<k-form-controls
						v-else
						:editor="editor"
						:has-diff="hasDiff"
						:is-locked="isLocked"
						:is-processing="isProcessing"
						:modified="modified"
						size="xs"
						@discard="$emit('discard', $event)"
						@submit="$emit('submit', $event)"
					/>
				</template>

				<k-button
					v-if="mode === 'form'"
					:aria-checked="isPinned"
					:title="$t('preview.browser.pin')"
					:theme="isPinned ? 'info' : 'passive'"
					:variant="isPinned ? 'filled' : 'none'"
					icon="pushpin"
					role="switch"
					size="sm"
					@click="$emit('pin')"
				/>
				<k-button
					v-if="open"
					:link="open"
					icon="open"
					size="xs"
					target="_blank"
					@click="$emit('open')"
				/>
			</k-button-group>
		</header>

		<k-iframe
			ref="iframe"
			:src="src"
			:title="label ?? $t('preview')"
			:viewport="viewport"
			class="k-preview-browser-frame"
			@load="onLoad"
			@loadstart="isLoading = true"
			@resize="width = $event.detail.width"
			@scale="scale = $event"
		/>

		<footer v-if="size !== null" class="k-preview-browser-footer">
			<p class="k-preview-headline">
				<k-icon :type="size.icon" />
				{{ size.label }}: {{ viewport ?? Math.round(width) }}px
			</p>
			<k-button
				v-if="canFit === true"
				:text="$helper.number.format(scale, { style: 'percent' })"
				:title="$t('preview.browser.fit')"
				class="k-preview-browser-scale"
				icon="zoom-in"
				size="xs"
				@click="$emit('fit')"
			/>
			<p
				v-else-if="viewport !== null"
				class="k-preview-headline k-preview-browser-scale"
			>
				<k-icon type="zoom-in" />
				{{ $helper.number.format(scale, { style: "percent" }) }}
			</p>
		</footer>
	</div>
</template>

<script>
import { props } from "@/components/Forms/FormControls.vue";

/**
 * Checks if a link points to the (relative) URL or a path below it
 */
function isLinkBelow(link, url) {
	const base = new URL(url, location.origin);
	const path = base.pathname.replace(/\/$/, "");

	return (
		link.origin === base.origin &&
		(link.pathname === path || link.pathname.startsWith(path + "/"))
	);
}

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [props],
	props: {
		/**
		 * Whether the browser is as wide as its place allows,
		 * so that its scale can't grow
		 * @since 6.1.0
		 */
		isFitted: {
			default: true,
			type: Boolean
		},
		isPinned: Boolean,
		label: String,
		src: String,
		mode: String,
		open: String,
		/**
		 * Selected size, shown in the footer
		 * @since 6.1.0
		 */
		size: {
			default: null,
			type: Object
		},
		/**
		 * Smallest width to render the site at, in pixels;
		 * scaled down when the browser is narrower
		 * @since 6.1.0
		 */
		viewport: {
			default: null,
			type: Number
		}
	},
	emits: ["discard", "fit", "navigate", "open", "pin", "scroll", "submit"],
	data() {
		return {
			isLoading: false,
			scale: 1,
			width: 0
		};
	},
	computed: {
		/**
		 * Whether the browser can grow to show the page larger
		 */
		canFit() {
			return this.isFitted === false && this.scale < 1;
		},
		/**
		 * Window of the shown page
		 */
		window() {
			return this.$refs.iframe?.window;
		}
	},
	methods: {
		/**
		 * Returns the currently visible iframe element
		 * @deprecated 6.1.0 Use `window` instead
		 */
		activeIframe() {
			return this.$refs.iframe?.iframe(this.$refs.iframe.active);
		},
		/**
		 * Adds a cache-busting param to force an iframe reload
		 * @deprecated 6.1.0 Use `reload()` instead, which adds the param itself
		 */
		addReloadParam(src) {
			const url = new URL(src, window.location.origin);
			url.searchParams.set("_reload", Date.now());
			return url.toString();
		},
		/**
		 * Returns iframe element by index (0 = A, 1 = B)
		 * @deprecated 6.1.0 Use `window` instead
		 */
		getIframe(index) {
			return this.$refs.iframe?.iframe(index);
		},
		/**
		 * Checks if a link points to the Panel
		 */
		isPanelLink(link) {
			return isLinkBelow(link, this.$panel.urls.panel);
		},
		/**
		 * Checks if a link points to the site, which also
		 * requires it to be inside the site's install subfolder
		 */
		isSiteLink(link) {
			return isLinkBelow(link, this.$panel.urls.site);
		},
		/**
		 * Double-buffered load:
		 * - set src on the inactive iframe
		 * - swap to it once the load finishes
		 * @deprecated 6.1.0 Change `src` or use `reload()` instead
		 */
		loadSrc(src, { force = false } = {}) {
			this.$refs.iframe.loadSrc(src, { force });
		},
		/**
		 * Handle link clicks inside the iframe
		 */
		onClick(e) {
			const link = e.target.closest("a");

			if (link === null || link.href === "" || link.onclick !== null) {
				return;
			}

			// open external links and Panel links in new tab
			if (this.isSiteLink(link) === false || this.isPanelLink(link) === true) {
				link.target = "_blank";
				return;
			}

			e.preventDefault();

			if (this.isPinned === true) {
				this.$emit("navigate", { browser: link.href });
			} else {
				this.$emit("navigate", { view: link.href });
			}
		},
		/**
		 * Follows redirects of the shown page and
		 * handles its link clicks and scrolling
		 */
		onLoad(iframe) {
			const document = iframe.contentDocument;
			this.isLoading = false;

			// cross-origin pages hide their document, so the browser
			// can't follow their redirects, link clicks or scrolling
			if (!document) {
				return;
			}

			// if the browser got redirected during load
			// navigate to the proper preview URL for this new URL
			// (but only if the new URL doesn't already contain _version and _token)
			if (iframe.src !== document.URL) {
				const url = new URL(document.URL);

				if (
					url.searchParams.has("_token") === false ||
					url.searchParams.has("_version") === false
				) {
					return this.$emit("navigate", { browser: url });
				}
			}

			// capture all link clicks inside the iframe, also of links
			// added later or whose own handlers stop the propagation
			document.addEventListener("click", this.onClick, { capture: true });
			document.addEventListener("scroll", this.onScroll);
		},
		/**
		 * @since 6.1.0
		 */
		onScroll(event) {
			this.$emit("scroll", event);
		},
		/**
		 * Refresh the iframe (e.g. for content updates)
		 */
		reload() {
			this.$refs.iframe.reload();
		},
		/**
		 * Restore an iframe URL and scroll position
		 * (only when iframe browser is pinned)
		 * @deprecated 6.0.3 Open the preview view with the `browser` query instead
		 */
		restore(browser) {
			// if the browser isn't pinned, we keep it as loaded with the view
			if (!this.isPinned) {
				return;
			}

			this.$refs.iframe.restore(browser);
		},
		/**
		 * Scrolls the active iframe to a given position
		 */
		scrollTo(y) {
			this.$refs.iframe.scrollTo(y);
		},
		/**
		 * Returns the current iframe URL and scroll position,
		 * so that these can be restored, if needed
		 * @deprecated 6.0.3 Only needed for the deprecated `restore()`
		 */
		store() {
			return this.$refs.iframe.store();
		}
	}
};
</script>

<style>
:root {
	--preview-browser-color-background: var(--input-color-back);
}
.k-preview-browser {
	container-type: inline-size;
	display: flex;
	flex-direction: column;
	position: relative;
	border-radius: var(--rounded-lg);
	box-shadow: var(--shadow-xl);
	background: var(--preview-browser-color-background);
	overflow: hidden;
	border: 1px solid var(--color-border);
}
.k-preview-browser-header,
.k-preview-browser-footer {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: var(--spacing-6);
	background: var(--preview-browser-color-background);
	color: var(--color-text);
	padding-inline: var(--spacing-2);
	height: var(--input-height);
}
.k-preview-browser-header {
	border-bottom: 1px solid var(--color-border);
}
.k-preview-browser .k-preview-headline {
	font-size: var(--text-xs);
}
.k-preview-browser-scale {
	--button-padding: var(--spacing-1);
	gap: var(--spacing-1);
	font-size: var(--text-xs);
}
.k-preview-browser-message {
	font-size: var(--text-xs);
	display: flex;
	margin-inline-end: var(--spacing-1);
	color: var(--color-text-dimmed);
}
.k-preview-browser-frame {
	flex-grow: 1;
}
.k-preview-browser-footer {
	border-top: 1px solid var(--color-border);
	color: var(--color-text-dimmed);
}
@container (max-width: 30rem) {
	.k-preview-browser-message {
		display: none;
	}
}
</style>
