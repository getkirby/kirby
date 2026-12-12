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
import Panel from "@/components/View/Panel.vue";
import PreviewBrowser from "./PreviewBrowser.vue";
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

	// computed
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

			expect(browsers()).toStrictEqual([1440, 1440]);

			await wrapper.vm.onSize("small");

			expect(browsers()).toStrictEqual([390, 390]);
		});

		it("passes no size below 60rem", async () => {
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
