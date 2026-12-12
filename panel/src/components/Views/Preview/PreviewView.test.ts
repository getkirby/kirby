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
import type { Window as HappyWindow } from "happy-dom";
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
 * Gives the form mode grid a content width of 1600px with a 12px gap,
 * the browser a width of 800px and the root a font size of 16px
 */
async function layout(wrapper: ReturnType<typeof mount>, rem = 16) {
	const grid = wrapper.find(".k-preview-view-grid").element;
	const browser = wrapper.findComponent(PreviewBrowser).element;
	const realGCS = window.getComputedStyle.bind(window);

	Object.defineProperty(browser, "offsetWidth", { value: 800 });
	vi.spyOn(window, "getComputedStyle").mockImplementation((el) => {
		if (el === grid) {
			return { columnGap: "12px" } as CSSStyleDeclaration;
		}

		if (el === document.documentElement) {
			return { fontSize: rem + "px" } as CSSStyleDeclaration;
		}

		return realGCS(el);
	});

	// as the resize observer reports it
	grid.dispatchEvent(new CustomEvent("resize", { detail: { width: 1600 } }));
	await wrapper.vm.$nextTick();
}

/**
 * Resizes the window, e.g. across the 60rem breakpoint
 */
function screen(width: number) {
	const { happyDOM } = window as unknown as HappyWindow;
	happyDOM.setViewport({ width });
	onTestFinished(() => happyDOM.setViewport({ width: 1024 }));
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

		it("offers the fluid size first", () => {
			const wrapper = mount();
			const buttons = wrapper.findAll(".k-preview-sizes .k-button");

			expect(buttons.map((button) => button.attributes("title"))).toStrictEqual(
				["100%", "390px", "820px", "1440px"]
			);
		});

		it("starts with the fluid size", () => {
			const wrapper = mount();
			expect(wrapper.vm.size).toBe("fluid");
		});

		it("starts with the last size without a fluid one", () => {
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
	describe("share computed", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$size");
			localStorage.removeItem("kirby$preview$split");
		});

		it("reports the share that fits the window", async () => {
			localStorage.setItem("kirby$preview$split", "90");

			const wrapper = mount({ mode: "form" });
			await layout(wrapper);

			const handle = wrapper.find(".k-preview-view-resizer");
			expect(handle.attributes("aria-valuenow")).toBe("79");
			expect(wrapper.vm.split).toBe(90);
		});

		it("reports the share the selected size allows", async () => {
			const wrapper = mount({ mode: "form" });
			await wrapper.vm.onSize("small");
			await layout(wrapper);

			// 390px of 1600px
			const handle = wrapper.find(".k-preview-view-resizer");
			expect(handle.attributes("aria-valuenow")).toBe("24");
		});
	});

	describe("viewport computed", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$size");
		});

		it("passes the selected size to the browsers", async () => {
			const wrapper = mount({ mode: "compare" });
			await wrapper.vm.onSize("small");

			const browsers = wrapper.findAllComponents(PreviewBrowser);
			expect(
				browsers.map((browser) => browser.props("viewport"))
			).toStrictEqual(["390px", "390px"]);
		});

		it("passes no size for the fluid size", () => {
			const wrapper = mount();

			expect(
				wrapper.findComponent(PreviewBrowser).props("viewport")
			).toBeNull();
		});

		it("passes no size below 60rem", () => {
			localStorage.setItem("kirby$preview$size", "large");
			screen(800);
			const wrapper = mount();

			expect(
				wrapper.findComponent(PreviewBrowser).props("viewport")
			).toBeNull();
		});

		it("follows the window across 60rem", async () => {
			localStorage.setItem("kirby$preview$size", "large");
			screen(800);
			const wrapper = mount();
			screen(1024);
			await wrapper.vm.$nextTick();

			expect(wrapper.findComponent(PreviewBrowser).props("viewport")).toBe(
				"1440px"
			);
		});
	});

	// lifecycle
	describe("beforeUnmount hook", () => {
		it("stops observing the grid", () => {
			const unobserve = vi.spyOn(window.panel.observers.resize, "unobserve");
			const wrapper = mount({ mode: "form" });
			const grid = wrapper.find(".k-preview-view-grid").element;
			wrapper.unmount();

			expect(unobserve).toHaveBeenCalledWith(grid);
		});
	});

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

		it("observes the grid", () => {
			const observe = vi.spyOn(window.panel.observers.resize, "observe");
			const wrapper = mount({ mode: "form" });

			expect(observe).toHaveBeenCalledWith(
				wrapper.find(".k-preview-view-grid").element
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

		it("stops following the window across 60rem", () => {
			screen(800);
			const wrapper = mount();
			wrapper.unmount();
			screen(1024);

			expect(wrapper.vm.isWide).toBe(false);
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

	describe("onResize()", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$split");
		});

		it("follows the pointer", async () => {
			const wrapper = mount({ mode: "form" });
			const handle = wrapper.find(".k-preview-view-resizer");
			await layout(wrapper);

			await handle.trigger("pointerdown", { clientX: 800 });
			await handle.trigger("pointermove", { clientX: 960 });

			expect(wrapper.vm.split).toBe(60);
		});

		it("follows the pointer in RTL", async () => {
			vi.spyOn(window.panel, "direction", "get").mockReturnValue("rtl");
			const wrapper = mount({ mode: "form" });
			const handle = wrapper.find(".k-preview-view-resizer");
			await layout(wrapper);

			await handle.trigger("pointerdown", { clientX: 800 });
			await handle.trigger("pointermove", { clientX: 960 });

			expect(wrapper.vm.split).toBe(40);
		});

		it("stops when the pointer is released", async () => {
			const wrapper = mount({ mode: "form" });
			const handle = wrapper.find(".k-preview-view-resizer");
			await layout(wrapper);

			await handle.trigger("pointerdown", { clientX: 800 });
			await handle.trigger("lostpointercapture");
			await handle.trigger("pointermove", { clientX: 960 });

			expect(wrapper.vm.split).toBe(68);
		});
	});

	describe("onResizeKey()", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$split");
		});

		it("moves the edge with the arrow keys", async () => {
			const wrapper = mount({ mode: "form" });
			const handle = wrapper.find(".k-preview-view-resizer");
			await layout(wrapper);

			await handle.trigger("keydown", { key: "ArrowLeft" });
			expect(wrapper.vm.split).toBe(66);

			await handle.trigger("keydown", { key: "ArrowRight" });
			await handle.trigger("keydown", { key: "ArrowRight" });
			expect(wrapper.vm.split).toBe(70);
		});

		it("moves the edge with the arrow keys in RTL", async () => {
			vi.spyOn(window.panel, "direction", "get").mockReturnValue("rtl");
			const wrapper = mount({ mode: "form" });
			const handle = wrapper.find(".k-preview-view-resizer");
			await layout(wrapper);

			await handle.trigger("keydown", { key: "ArrowLeft" });
			expect(wrapper.vm.split).toBe(70);
		});

		it("moves from the visible edge if the stored share does not fit", async () => {
			localStorage.setItem("kirby$preview$split", "90");

			const wrapper = mount({ mode: "form" });
			const handle = wrapper.find(".k-preview-view-resizer");
			await layout(wrapper);

			await handle.trigger("keydown", { key: "ArrowLeft" });
			expect(wrapper.vm.split).toBe(77.25);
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
				"pages/photography+trees/preview/changes"
			);
		});

		it("opens the preview of the site", () => {
			const wrapper = mount();
			wrapper.vm.onTreeNavigate({ id: "/" });

			expect(window.panel.view.open).toHaveBeenCalledWith(
				"site/preview/changes"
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
				"pages/photography/preview/changes"
			);
		});
	});

	describe("resize()", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$split");
		});

		it("starts with 68% for the browser", () => {
			const wrapper = mount({ mode: "form" });
			const grid = wrapper.find(".k-preview-view-grid");

			expect(grid.attributes("style")).toContain("--preview-split: 68%");
		});

		it("restores a stored share", () => {
			localStorage.setItem("kirby$preview$split", "40");

			const wrapper = mount({ mode: "form" });
			const grid = wrapper.find(".k-preview-view-grid");
			expect(grid.attributes("style")).toContain("--preview-split: 40%");
		});

		it("sets and remembers the share", async () => {
			const wrapper = mount({ mode: "form" });
			await layout(wrapper);
			wrapper.vm.resize(50);
			await wrapper.vm.$nextTick();

			const grid = wrapper.find(".k-preview-view-grid");
			expect(grid.attributes("style")).toContain("--preview-split: 50%");
			expect(localStorage.getItem("kirby$preview$split")).toBe("50");
		});

		it("keeps browser and form at least 20rem wide", async () => {
			const wrapper = mount({ mode: "form" });
			await layout(wrapper);

			wrapper.vm.resize(10);
			expect(wrapper.vm.split).toBe(20);

			// 100% minus 20rem for the form and the 12px gap
			wrapper.vm.resize(90);
			expect(wrapper.vm.split).toBe(79.25);
		});

		it("measures the 20rem with the root font size", async () => {
			const wrapper = mount({ mode: "form" });
			await layout(wrapper, 20);

			wrapper.vm.resize(10);
			expect(wrapper.vm.split).toBe(25);
		});
	});
});
