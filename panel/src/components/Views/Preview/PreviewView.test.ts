import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	onTestFinished,
	vi
} from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import Split from "@/components/Layout/Split.vue";
import Panel from "@/components/View/Panel.vue";
import PreviewBrowser from "./PreviewBrowser.vue";
import PreviewSizes from "./PreviewSizes.vue";
import PreviewView from "./PreviewView.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(PreviewView, {
		props: {
			api: "pages/photography",
			id: "photography",
			link: "/pages/photography",
			lock: { isLocked: false, user: {} },
			mode: "changes",
			src: {},
			versions: { changes: {} },
			...props
		},
		attrs,
		global: {
			stubs: {
				"k-dropdown": true,
				"k-page-tree": true,
				"k-preview-browser": true
			}
		}
	});
}

/**
 * Opens the remote preview and collects the messages it receives
 */
function remote(wrapper: ReturnType<typeof mount>) {
	const messages: unknown[] = [];
	const channel = new BroadcastChannel("preview$photography");
	channel.addEventListener("message", (e) => messages.push(e.data));

	wrapper.findComponent(PreviewBrowser).vm.$emit("open");

	// the view disconnects itself when it unmounts
	onTestFinished(() => channel.close());

	return messages;
}

describe("k-preview-view", () => {
	beforeEach(() => {
		window.panel.view.path = "/pages/photography/preview/changes";
		window.panel.view.props = {
			api: "pages/photography",
			versions: { changes: {}, latest: {} }
		};
		vi.spyOn(window.panel.view, "open").mockResolvedValue(
			window.panel.view.state()
		);
		vi.spyOn(window.panel.view, "refresh").mockResolvedValue(undefined);
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Panel, "k-preview-view");
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("sizes prop", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$size");
		});

		it("offers the responsive size first", () => {
			const wrapper = mount();
			const sizes = wrapper.findComponent(PreviewSizes).props("sizes")!;

			expect(Object.keys(sizes)).toStrictEqual([
				"responsive",
				"small",
				"medium",
				"large"
			]);
		});

		it("labels the default sizes", () => {
			window.panel.translation.set({
				data: {
					"preview.size.large": "Desktop",
					"preview.size.medium": "Tablet",
					"preview.size.responsive": "Responsive",
					"preview.size.small": "Mobile"
				}
			});

			const wrapper = mount();
			const sizes = wrapper.findComponent(PreviewSizes).props("sizes")!;

			expect(Object.values(sizes).map((size) => size.label)).toStrictEqual([
				"Responsive",
				"Mobile",
				"Tablet",
				"Desktop"
			]);
		});

		it("leaves out the sizes below 60rem", () => {
			window.panel.isNarrow = true;
			const wrapper = mount();
			expect(wrapper.findComponent(PreviewSizes).exists()).toBe(false);
		});

		it("starts with the responsive size", () => {
			const wrapper = mount();
			expect(wrapper.vm.size).toBe("responsive");
		});

		it("starts with the last size without a responsive one", () => {
			const wrapper = mount({
				sizes: {
					small: { icon: "mobile", width: "390px" },
					large: { icon: "display", width: "1440px" }
				}
			});

			expect(wrapper.vm.size).toBe("large");
		});

		it("restores a stored size", () => {
			localStorage.setItem("kirby$preview$size", "small");

			const wrapper = mount();
			expect(wrapper.vm.size).toBe("small");
		});
	});

	// computed
	describe("split computed", () => {
		// a size without a fixed width leaves the share to the user
		const sizes = { full: { icon: "expand-horizontal", width: "100%" } };

		afterEach(() => {
			localStorage.removeItem("kirby$preview$shares");
			localStorage.removeItem("kirby$preview$size");
			localStorage.removeItem("kirby$preview$stacked");
		});

		it("fits the browser to a fixed size", () => {
			localStorage.setItem("kirby$preview$size", "large");
			const split = mount({ mode: "form" }).findComponent(Split);
			expect(split.props()).toMatchObject({
				axis: "inline",
				label: "preview",
				max: "var(--preview-width)",
				min: "20rem",
				value: 100
			});
		});

		it("fits a fixed size without a share of its own", () => {
			localStorage.setItem("kirby$preview$size", "large");
			localStorage.setItem("kirby$preview$shares", '{"small":60}');
			const split = mount({ mode: "form" }).findComponent(Split);
			expect(split.props("value")).toBe(100);
		});

		it("gives the browser 68% without a fixed size", () => {
			const split = mount({ mode: "form", sizes }).findComponent(Split);
			expect(split.props("value")).toBe(68);
		});

		it("restores the share of the selected size", () => {
			localStorage.setItem("kirby$preview$size", "large");
			localStorage.setItem("kirby$preview$shares", '{"large":40,"small":60}');
			const split = mount({ mode: "form" }).findComponent(Split);
			expect(split.props("value")).toBe(40);
		});

		it("restores the share above the form below 60rem", () => {
			localStorage.setItem("kirby$preview$size", "large");
			localStorage.setItem("kirby$preview$shares", '{"large":60}');
			localStorage.setItem("kirby$preview$stacked", "40");
			window.panel.isNarrow = true;
			const split = mount({ mode: "form" }).findComponent(Split);
			expect(split.props("value")).toBe(40);
		});

		it("stacks browser and form in half below 60rem", () => {
			window.panel.isNarrow = true;
			const split = mount({ mode: "form" }).findComponent(Split);
			expect(split.props()).toMatchObject({
				axis: "block",
				max: undefined,
				min: "10rem",
				value: 50
			});
		});
	});

	describe("viewport computed", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$size");
		});

		it("passes the selected size to the browsers", async () => {
			const wrapper = mount({ mode: "compare" });
			const browsers = () =>
				wrapper
					.findAllComponents(PreviewBrowser)
					.map((browser) => browser.props("viewport"));

			await wrapper.vm.onSize("small");

			expect(browsers()).toStrictEqual([390, 390]);
		});

		it("passes no size for the responsive size", () => {
			const wrapper = mount();
			expect(
				wrapper.findComponent(PreviewBrowser).props("viewport")
			).toBeNull();
		});

		it("passes no size below 60rem", async () => {
			localStorage.setItem("kirby$preview$size", "large");
			window.panel.isNarrow = true;
			const wrapper = mount();
			const browser = wrapper.findComponent(PreviewBrowser);

			expect(browser.props("viewport")).toBeNull();

			window.panel.isNarrow = false;
			await wrapper.vm.$nextTick();

			expect(browser.props("viewport")).toBe(1440);
		});

		it("passes no size without a pixel width", () => {
			const wrapper = mount({
				sizes: { wide: { icon: "display", width: "60rem" } }
			});

			expect(
				wrapper.findComponent(PreviewBrowser).props("viewport")
			).toBeNull();
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		const changes = [
			["content.discard", { api: "pages/photography", language: "en" }],
			["content.publish", { api: "pages/photography", language: "en" }],
			["content.save", { api: "pages/photography", language: "en" }],
			["model.update", { path: "pages/photography" }]
		] as const;

		it.each(changes)("reloads the browser on %s", (event, data) => {
			const wrapper = mount({ mode: "form" });
			const reload = vi.spyOn(
				wrapper.findComponent(PreviewBrowser).vm,
				"reload"
			);
			window.panel.events.emit(event, data);

			expect(reload).toHaveBeenCalledOnce();
		});

		it("announces changes to the remote preview", async () => {
			const wrapper = mount({ mode: "form" });
			const messages = remote(wrapper);
			window.panel.events.emit("content.save", {
				api: "pages/photography",
				language: "en"
			});

			await vi.waitFor(() =>
				expect(messages).toStrictEqual([{ on: "host:changes" }])
			);
		});
	});

	describe("unmounted hook", () => {
		it("lets the remote preview exit", async () => {
			const wrapper = mount({ mode: "form" });
			const messages = remote(wrapper);
			wrapper.unmount();

			await vi.waitFor(() =>
				expect(messages).toStrictEqual([{ on: "remote:exit" }])
			);
		});

		it("closes the channel to the remote preview", () => {
			const wrapper = mount({ mode: "form" });
			remote(wrapper);
			const channel = wrapper.vm.channel as BroadcastChannel | null;
			const close = vi.spyOn(channel!, "close");
			wrapper.unmount();

			expect(close).toHaveBeenCalledOnce();
		});
	});

	// methods
	describe("browser()", () => {
		it("passes the selected size to the browsers", async () => {
			const wrapper = mount({
				mode: "compare",
				sizes: {
					small: { icon: "mobile", label: "Mobile", width: "390px" },
					large: { icon: "display", label: "Desktop", width: "1440px" }
				}
			});
			const sizes = () =>
				wrapper
					.findAllComponents(PreviewBrowser)
					.map((browser) => browser.props("size"));

			await wrapper.vm.onSize("small");

			expect(sizes()).toMatchObject([{ label: "Mobile" }, { label: "Mobile" }]);
		});

		it("fits the browsers outside form mode", () => {
			const wrapper = mount({ mode: "compare" });
			const browsers = wrapper.findAllComponents(PreviewBrowser);

			expect(browsers.map((browser) => browser.props("isFitted"))).toEqual([
				true,
				true
			]);
		});

		it("passes no size below 60rem", () => {
			window.panel.isNarrow = true;
			const wrapper = mount();

			expect(wrapper.findComponent(PreviewBrowser).props("size")).toBeNull();
		});
	});

	describe("exit()", () => {
		it("opens the model view on back", async () => {
			const wrapper = mount();
			await wrapper.findComponent(Button).trigger("click");

			expect(window.panel.view.open).toHaveBeenCalledWith("/pages/photography");
		});

		it("opens the model view on Esc", () => {
			mount();
			window.panel.events.emit("keydown.esc");

			expect(window.panel.view.open).toHaveBeenCalledWith("/pages/photography");
		});

		it("ignores back while overlays are open", async () => {
			window.panel.dialog.isOpen = true;

			const wrapper = mount();
			await wrapper.findComponent(Button).trigger("click");

			expect(window.panel.view.open).not.toHaveBeenCalled();
		});

		it("ignores Esc while overlays are open", () => {
			window.panel.drawer.isOpen = true;

			mount();
			window.panel.events.emit("keydown.esc");

			expect(window.panel.view.open).not.toHaveBeenCalled();
		});
	});

	describe("onBeforeUnload()", () => {
		it("lets the remote preview exit", async () => {
			const wrapper = mount({ mode: "form" });
			const messages = remote(wrapper);
			window.panel.events.emit("beforeunload", new Event("beforeunload"));

			await vi.waitFor(() =>
				expect(messages).toStrictEqual([{ on: "remote:exit" }])
			);
		});
	});

	describe("onRemote()", () => {
		it("hides the browser next to the form", async () => {
			const wrapper = mount({ mode: "form" });
			remote(wrapper);
			await wrapper.vm.$nextTick();

			// the empty pane leaves the whole split to the form
			const [pane] = wrapper.findComponent(Split).findAll(".k-split-pane");
			expect(pane.element.children).toHaveLength(0);
			expect(wrapper.findComponent(PreviewBrowser).exists()).toBe(false);
		});
	});

	describe("onScrollSyncing()", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$scroll");
		});

		it("starts with syncing on without a stored choice", () => {
			const wrapper = mount({ mode: "compare" });
			const toggle = wrapper.find(".k-preview-scroll-sync");
			expect(toggle.attributes("aria-checked")).toBe("true");
		});

		it("restores a stored choice", () => {
			localStorage.setItem("kirby$preview$scroll", "false");

			const wrapper = mount({ mode: "compare" });
			const toggle = wrapper.find(".k-preview-scroll-sync");
			expect(toggle.attributes("aria-checked")).toBe("false");
		});

		it("toggles syncing and remembers the choice", async () => {
			const wrapper = mount({ mode: "compare" });
			const toggle = wrapper.find(".k-preview-scroll-sync");
			await toggle.trigger("click");

			expect(toggle.attributes("aria-checked")).toBe("false");
			expect(localStorage.getItem("kirby$preview$scroll")).toBe("false");
		});
	});

	describe("onSplit()", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$shares");
			localStorage.removeItem("kirby$preview$size");
			localStorage.removeItem("kirby$preview$stacked");
		});

		it("remembers the share of the selected size", async () => {
			localStorage.setItem("kirby$preview$size", "large");
			const wrapper = mount({ mode: "form" });
			const split = wrapper.findComponent(Split);

			split.vm.$emit("input", 55);
			expect(localStorage.getItem("kirby$preview$shares")).toBeNull();

			split.vm.$emit("change", 55);
			await wrapper.vm.$nextTick();

			expect(split.props("value")).toBe(55);
			expect(localStorage.getItem("kirby$preview$shares")).toBe(
				JSON.stringify({ large: 55 })
			);
		});

		it("keeps the share of each size", async () => {
			localStorage.setItem("kirby$preview$size", "large");
			const wrapper = mount({ mode: "form" });
			const split = wrapper.findComponent(Split);

			split.vm.$emit("change", 40);
			await wrapper.vm.onSize("small");
			expect(split.props("value")).toBe(100);

			split.vm.$emit("change", 60);
			await wrapper.vm.onSize("large");
			expect(split.props("value")).toBe(40);

			expect(localStorage.getItem("kirby$preview$shares")).toBe(
				JSON.stringify({ large: 40, small: 60 })
			);
		});

		it("fits the browser to the size again", async () => {
			localStorage.setItem("kirby$preview$size", "large");
			localStorage.setItem("kirby$preview$shares", '{"large":40}');
			const wrapper = mount({ mode: "form" });
			const browser = wrapper.findComponent(PreviewBrowser);

			expect(browser.props("isFitted")).toBe(false);

			browser.vm.$emit("fit");
			await wrapper.vm.$nextTick();

			expect(browser.props("isFitted")).toBe(true);
			expect(wrapper.findComponent(Split).props("value")).toBe(100);
			expect(localStorage.getItem("kirby$preview$shares")).toBe(
				JSON.stringify({ large: 100 })
			);
		});

		it("remembers the share above the form below 60rem", async () => {
			window.panel.isNarrow = true;
			const wrapper = mount({ mode: "form" });
			const split = wrapper.findComponent(Split);

			split.vm.$emit("change", 40);
			await wrapper.vm.$nextTick();

			expect(split.props("value")).toBe(40);
			expect(localStorage.getItem("kirby$preview$stacked")).toBe("40");
			expect(localStorage.getItem("kirby$preview$shares")).toBeNull();
		});
	});

	describe("onTreeNavigate()", () => {
		it("closes the tree dropdown", () => {
			const wrapper = mount();
			const close = vi.spyOn(wrapper.findComponent(Dropdown).vm, "close");
			wrapper.vm.onTreeNavigate({ id: "photography/trees" });

			expect(close).toHaveBeenCalledOnce();
		});

		it("opens the preview of the selected page", () => {
			const wrapper = mount();
			wrapper.vm.onTreeNavigate({ id: "photography/trees" });

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"pages/photography+trees/preview/changes",
				{ query: { browser: null } }
			);
		});

		it("opens the preview of the site", () => {
			const wrapper = mount();
			wrapper.vm.onTreeNavigate({ id: "/" });

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"site/preview/changes",
				{ query: { browser: null } }
			);
		});

		it("ignores the current page", () => {
			const wrapper = mount();
			wrapper.vm.onTreeNavigate({ id: "photography" });

			expect(window.panel.view.open).not.toHaveBeenCalled();
		});

		it("reopens the current page when forced", () => {
			const wrapper = mount();
			wrapper.vm.onTreeNavigate({ id: "photography" }, true);

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"pages/photography/preview/changes",
				{ query: { browser: null } }
			);
		});
	});

	describe("onViewNavigate()", () => {
		it("opens the view", () => {
			const wrapper = mount({ mode: "form" });
			wrapper.vm.onViewNavigate("pages/photography+trees/preview/form");

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"pages/photography+trees/preview/form",
				{ query: { browser: null } }
			);
		});

		it("keeps a pinned browser on its page", () => {
			const wrapper = mount({
				mode: "form",
				src: {
					changes:
						"https://example.com/photography?_token=abc&_version=changes&_preview=true"
				}
			});
			wrapper.findComponent(PreviewBrowser).vm.$emit("pin");
			wrapper.vm.onViewNavigate("pages/photography+trees/preview/form");

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"pages/photography+trees/preview/form",
				{ query: { browser: "https://example.com/photography" } }
			);
		});

		it("keeps a pinned browser on its relative page", () => {
			const wrapper = mount({
				mode: "form",
				src: {
					changes: "/photography?_token=abc&_version=changes&_preview=true"
				}
			});
			wrapper.findComponent(PreviewBrowser).vm.$emit("pin");
			wrapper.vm.onViewNavigate("pages/photography+trees/preview/form");

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"pages/photography+trees/preview/form",
				{ query: { browser: window.location.origin + "/photography" } }
			);
		});

		it("keeps the query of a pinned page", () => {
			const wrapper = mount({
				mode: "form",
				src: {
					changes:
						"https://example.com/photography?page=2&_token=abc&_version=changes&_preview=true"
				}
			});
			wrapper.findComponent(PreviewBrowser).vm.$emit("pin");
			wrapper.vm.onViewNavigate("pages/photography+trees/preview/form");

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"pages/photography+trees/preview/form",
				{ query: { browser: "https://example.com/photography?page=2" } }
			);
		});

		it("ignores a pin left over from the form", () => {
			const wrapper = mount({
				mode: "compare",
				src: { changes: "https://example.com/photography?_preview=true" }
			});
			wrapper.vm.togglePin();
			wrapper.vm.onViewNavigate("pages/photography+trees/preview/compare");

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"pages/photography+trees/preview/compare",
				{ query: { browser: null } }
			);
		});
	});

	describe("pixels()", () => {
		it("returns the width of a fixed size", () => {
			const wrapper = mount();
			expect(wrapper.vm.pixels("390px")).toBe(390);
			expect(wrapper.vm.pixels("100%")).toBeNull();
			expect(wrapper.vm.pixels("60rem")).toBeNull();
		});
	});
});
