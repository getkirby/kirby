import { defineComponent, h, resolveComponent } from "vue";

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
		 * Hook up the back button
		 */
		this.$panel.events.on("popstate", () => {
			this.$panel.open(window.location.href);
		});

		/**
		 * Clean drag & drop info
		 */
		this.$panel.events.on("drop", () => {
			this.$panel.drag.stop();
		});
	},
	unmounted() {
		this.$panel.events.unsubscribe();
	},
	render() {
		// a view composed as UI tree on the server; keyed by
		// path, as all of them share their root component
		if (this.component && Object.keys(this.$panel.view.slots).length > 0) {
			return h(resolveComponent("k-node"), {
				key: this.$panel.view.path ?? undefined,
				node: {
					component: this.component,
					props: this.view,
					slots: this.$panel.view.slots
				}
			});
		}

		if (this.component) {
			return h(resolveComponent(this.component), {
				key: this.component,
				...this.view
			});
		}

		return null;
	}
});
