import { reactive } from "vue";
import Feature, {
	defaults as featureDefaults,
	type FeatureState
} from "./feature";
import type Panel from "./panel";
import { replace, type TreeNode } from "./tree";

export type ViewState = FeatureState & {
	breadcrumb: {
		link: string;
		label: string;
		icon?: string;
	}[];
	breadcrumbLabel: string | null;
	icon: string | null;
	id: string | null;
	link: string | null;
	search: string;
	// children of a view composed as UI tree on the server
	slots: Record<string, TreeNode[]>;
	// timestamp from the backend to force refresh the reactive state
	timestamp: number | null;
	title: string | null;
};

export function defaults(): ViewState {
	return {
		...featureDefaults(),
		breadcrumb: [],
		breadcrumbLabel: null,
		icon: null,
		id: null,
		link: null,
		search: "pages",
		slots: {},
		timestamp: null,
		title: null
	};
}

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default function View(panel: Panel) {
	const parent = Feature(panel, "view", defaults());

	return reactive({
		...parent,

		/**
		 * Load a view from the server and
		 * cancel any previous request
		 */
		async load(
			url: string | URL,
			options: Partial<Prettify<ViewState>> & {
				silent?: boolean;
			} = {}
		): Promise<Prettify<ViewState>> {
			// cancel any previous request
			this.abortController?.abort();

			return parent.load.call(this, url, options);
		},

		/**
		 * Replaces the nodes of a composed view that the
		 * server found changed, e.g. after a dialog submit
		 * @since 7.0.0
		 */
		patch(patches: Record<string, TreeNode | Partial<ViewState>>): void {
			for (const [path, node] of Object.entries(patches)) {
				// the view itself changed
				if (path === "root") {
					this.set({ ...this.state(), ...(node as Partial<ViewState>) });
					continue;
				}

				const root = replace(
					{ component: this.component!, props: this.props, slots: this.slots },
					path,
					node as TreeNode
				);

				this.slots = (root as { slots: ViewState["slots"] }).slots;
			}
		},

		/**
		 * Setting the active view state
		 * will also change the document title
		 * and the browser URL
		 */
		set(state: Partial<Prettify<ViewState>>): Prettify<ViewState> {
			// reuse the parent state setter, but with
			// the view bound as this
			const result = parent.set.call(this, state);

			// change the document title
			panel.title = this.title;

			// get the current url
			const url = this.url().toString();

			// change the browser location and reset the scroll
			// position if the path changed
			if (window.location.toString() !== url) {
				window.history.pushState(null, "", url);
				window.scrollTo(0, 0);
			}

			return result;
		},

		/**
		 * Submitting view form values is not implemented yet
		 */
		async submit(): Promise<never> {
			throw new Error("Not yet implemented");
		}
	});
}
