import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import Panel from "./panel";
import View from "./view";

describe("panel.view", () => {
	beforeEach(() => {
		vi.stubGlobal("location", new URL("http://localhost:3000/"));
	});

	afterEach(() => {
		document.title = "";
	});

	describe("state", () => {
		it("should have a default state", async () => {
			const panel = Panel.create(app);
			const view = View(panel);

			const state = {
				breadcrumb: [],
				breadcrumbLabel: null,
				component: null,
				icon: null,
				id: null,
				isLoading: false,
				link: null,
				on: {},
				path: null,
				props: {},
				query: {},
				referrer: null,
				search: "pages",
				slots: {},
				timestamp: null,
				title: null
			};

			expect(view.key()).toStrictEqual("view");
			expect(view.state()).toStrictEqual(state);
		});
	});

	describe("load()", () => {
		it("should abort a previous request when a new one starts", async () => {
			const panel = Panel.create(app);
			// make panel.open hang so the first load doesn't finish before the second starts
			panel.open = () => new Promise(() => {});

			const view = View(panel);

			view.load("/first");
			const firstController = view.abortController;

			view.load("/second");

			expect(firstController?.signal.aborted).toBe(true);
		});
	});

	describe("patch()", () => {
		const header = { component: "k-header", slots: { default: ["A"] } };
		const stats = { tag: "dl", children: [{ tag: "dt", children: ["B"] }] };

		function create() {
			const panel = Panel.create(app);
			const view = View(panel);

			view.set({
				component: "k-panel-inside",
				path: "/system",
				props: { class: "k-system-view" },
				slots: { default: [header, stats] },
				title: "System"
			});

			return view;
		}

		it("should replace the changed nodes", () => {
			const view = create();

			view.patch({
				"root.default.1.default.0": { tag: "dt", children: ["C"] }
			});

			expect(view.slots.default[1]).toStrictEqual({
				tag: "dl",
				children: [{ tag: "dt", children: ["C"] }]
			});
			expect(view.slots.default[0]).toStrictEqual(header);
		});

		it("should set the view when the root changed", () => {
			const view = create();

			view.patch({
				root: {
					component: "k-panel-inside",
					props: { class: "k-system-view" },
					slots: { default: [header] },
					title: "Changed"
				}
			});

			expect(view.title).toStrictEqual("Changed");
			expect(view.path).toStrictEqual("/system");
			expect(view.slots.default).toStrictEqual([header]);
		});
	});

	describe("set()", () => {
		it("should set the panel title", async () => {
			const panel = Panel.create(app);
			const view = View(panel);

			view.set({ title: "Site" });

			expect(panel.title).toStrictEqual("Site");
		});

		it("should push the state", async () => {
			const pushState = vi.spyOn(window.history, "pushState");
			const panel = Panel.create(app);
			const view = View(panel);

			view.set({ path: "/site", title: "Site" });

			expect(pushState).toHaveBeenCalledWith(
				null,
				"",
				"http://localhost:3000/site"
			);
		});

		it("should reset scroll position when path changes", async () => {
			const scrollTo = vi
				.spyOn(window, "scrollTo")
				.mockImplementation(() => {});
			const panel = Panel.create(app);
			const view = View(panel);

			view.set({ path: "/site", title: "Site" });

			expect(scrollTo).toHaveBeenCalledWith(0, 0);
		});

		it("should not push state when URL has not changed", async () => {
			const pushState = vi.spyOn(window.history, "pushState");
			const panel = Panel.create(app);
			const view = View(panel);

			// set path to match the current location
			view.set({ path: window.location.toString(), title: "Site" });

			expect(pushState).not.toHaveBeenCalled();
		});
	});
});
