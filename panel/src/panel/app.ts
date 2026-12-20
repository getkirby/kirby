import { defineComponent, h, resolveComponent } from "vue";
import { isCurrent } from "./view";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default defineComponent({
	computed: {
		component() {
			return this.$panel.view.component;
		},
		view() {
			return this.$panel.view.props;
		}
	},
	created() {
		/**
		 * Delegate all required window events to the
		 * event emitter
		 */
		this.$panel.events.subscribe();

		/**
		 * Register all created plugins;
		 * a failing one doesn't stop the others
		 */
		for (const plugin of this.$panel.plugins.created) {
			try {
				plugin(this);
			} catch (error) {
				this.$panel.error(error);
			}
		}

		/**
		 * Hook up the back button;
		 * anchors don't leave the view
		 */
		this.$panel.events.on("popstate", () => {
			if (isCurrent(this.$panel.view.url()) === true) {
				return;
			}

			this.$panel.open(window.location.href);
		});

		/**
		 * Clean drag & drop info
		 */
		this.$panel.events.on("drop", () => {
			this.$panel.drag.stop();
		});
	},
	mounted() {
		// the browser gives up on the anchor
		// before the view has been rendered
		try {
			const id = decodeURIComponent(window.location.hash.slice(1));
			document.getElementById(id)?.scrollIntoView();
		} catch {
			// a malformed anchor points nowhere
		}
	},
	unmounted() {
		this.$panel.events.unsubscribe();
	},
	render() {
		if (this.component) {
			return h(resolveComponent(this.component), {
				key: this.component,
				...this.view
			});
		}

		return null;
	}
});
