import { reactive } from "vue";
import Feature, {
	defaults as featureDefaults,
	type FeatureState
} from "./feature";
import type Panel from "./panel";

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
		timestamp: null,
		title: null
	};
}

/**
 * Checks if the browser location points to the given URL;
 * its hash only marks an anchor within the view
 */
export function isCurrent(url: URL): boolean {
	const location = new URL(window.location.href);
	location.hash = "";
	return location.toString() === url.toString();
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
			options: Partial<ViewState> & {
				silent?: boolean;
			} = {}
		): Promise<ViewState> {
			// cancel any previous request
			this.abortController?.abort();

			return parent.load.call(this, url, options);
		},

		/**
		 * Setting the active view state
		 * will also change the document title
		 * and the browser URL
		 */
		set(state: Partial<ViewState>): ViewState {
			// reuse the parent state setter, but with
			// the view bound as this
			const result = parent.set.call(this, state);

			// change the document title
			panel.title = this.title;

			// get the current url
			const url = this.url();

			// change the browser location and reset the scroll
			// position if the path changed
			if (isCurrent(url) === false) {
				window.history.pushState(null, "", url.toString());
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
