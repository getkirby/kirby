<template>
	<div
		:style="{ '--iframe-scale': scale }"
		class="k-iframe"
		@resize="width = $event.detail.width"
	>
		<iframe
			v-for="(url, index) in srcs"
			:key="index"
			:inert="active !== index"
			:src="url"
			:title="title"
			@load="onLoad(index)"
		/>
	</div>
</template>

<script>
/**
 * Resolves the URL like the iframe does,
 * to compare it with the iframe's `src`
 */
function resolve(src) {
	return new URL(src, document.baseURI).href;
}

/**
 * Shows a page in an iframe, which keeps the previous page
 * until the next one has loaded, and scales the page down
 * if it is rendered wider than the iframe.
 * Give the component a size.
 *
 * @example
 * <k-iframe src="https://getkirby.com" :viewport="1440" style="height: 30rem" />
 *
 * @since 6.1.0
 */
export default {
	props: {
		/**
		 * URL of the page
		 */
		src: {
			required: true,
			type: String
		},
		/**
		 * Accessible title of the page
		 */
		title: String,
		/**
		 * Smallest width to render the page at, in pixels;
		 * scaled down when the iframe is narrower
		 */
		viewport: Number
	},
	emits: ["load", "loadstart", "scale"],
	data() {
		return {
			active: 0,
			pending: null,
			scroll: null,
			srcs: [resolve(this.src), null],
			width: 0
		};
	},
	computed: {
		scale() {
			return Math.min(1, this.width / this.viewport) || 1;
		},
		window() {
			return this.iframe(this.active)?.contentWindow;
		}
	},
	watch: {
		scale(value) {
			this.$emit("scale", value);
		},
		src(value) {
			this.loadSrc(value);
		}
	},
	mounted() {
		this.$panel.observers.resize.observe(this.$el);
	},
	beforeUnmount() {
		this.$panel.observers.resize.unobserve(this.$el);
	},
	methods: {
		iframe(index) {
			return this.$el?.children[index];
		},
		/**
		 * Loads the page in the hidden iframe
		 * and shows it there once it has loaded
		 */
		loadSrc(src, { force = false, scroll = null } = {}) {
			this.pending = this.active === 0 ? 1 : 0;
			this.scroll = scroll;
			src = resolve(src);
			const iframe = this.iframe(this.pending);
			this.$emit("loadstart");

			// a cross-origin page doesn't tell whether it finished loading,
			// so the iframe loads it again if it already shows it
			if (iframe?.src === src && iframe.contentDocument === null) {
				force = true;
			}

			if (force === true) {
				const url = new URL(src);
				url.searchParams.set("_reload", Date.now());
				src = url.toString();
			}

			this.srcs[this.pending] = src;

			// shows the page right away if the hidden iframe already has it
			if (
				iframe?.src === src &&
				iframe.contentDocument?.readyState === "complete"
			) {
				this.onLoad(this.pending);
			}
		},
		onLoad(index) {
			const iframe = this.iframe(index);

			if (this.pending === index) {
				// restore the scroll position before the swap,
				// so that the iframe is already in place when it becomes
				// visible and a reload triggered right after the swap
				// doesn't pick up a scroll position of 0
				if (this.scroll !== null) {
					iframe.contentDocument?.defaultView.scrollTo({
						top: this.scroll,
						behavior: "instant"
					});
					this.scroll = null;
				}

				this.pending = null;
				this.active = index;
			}

			if (index === this.active) {
				/**
				 * The page is shown
				 * @property {HTMLIFrameElement} iframe
				 */
				this.$emit("load", iframe);
			}
		},
		/**
		 * Reloads the page and keeps its scroll position
		 */
		reload() {
			const iframe = this.iframe(this.active);
			const scroll = iframe?.contentDocument?.defaultView.scrollY;
			this.loadSrc(this.src, { force: true, scroll });
		},
		/**
		 * Shows a page stored by `store()` again
		 * @deprecated 6.1.0 Only for the deprecated `restore()` of `k-preview-browser`
		 */
		restore({ src, scroll }) {
			this.loadSrc(src, { scroll });
		},
		/**
		 * Scrolls the page to the position
		 */
		scrollTo(y) {
			this.iframe(this.active)?.contentDocument?.defaultView.scrollTo(0, y);
		},
		/**
		 * Returns the URL and scroll position of the page
		 * @deprecated 6.1.0 Only for the deprecated `store()` of `k-preview-browser`
		 */
		store() {
			const iframe = this.iframe(this.active);
			return {
				src: iframe?.src,
				scroll: iframe?.contentDocument?.defaultView.scrollY
			};
		}
	}
};
</script>

<style>
.k-iframe {
	position: relative;
	overflow: hidden;
}
.k-iframe > iframe {
	position: absolute;
	top: 0;
	left: 0;
	width: calc(100% / var(--iframe-scale));
	height: calc(100% / var(--iframe-scale));
	transform: scale(var(--iframe-scale));
	transform-origin: top left;
	border: 0;
	opacity: 0;
	pointer-events: none;
}
/* keep the shown iframe on top of the stack, Safari doesn't
   pass scroll events through an iframe with `pointer-events: none`
   to the one below */
.k-iframe > iframe:not([inert]) {
	z-index: 1;
	opacity: 1;
	pointer-events: auto;
}
</style>
