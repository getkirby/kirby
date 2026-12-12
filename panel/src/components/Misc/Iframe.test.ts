import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Iframe from "./Iframe.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(Iframe, {
		props: {
			src: "https://getkirby.com/test",
			...props
		},
		attrs
	});
}

/**
 * Fires the load event of an iframe with a fake page
 * at the given URL, scrolled to the given position
 */
async function load(
	wrapper: ReturnType<typeof mount>,
	index: number,
	url: string,
	scrollY = 0
) {
	const iframe = wrapper.findAll("iframe")[index];
	const page = document.implementation.createHTMLDocument();
	const window = { scrollTo: vi.fn(), scrollY };

	Object.defineProperty(page, "URL", { value: url });
	Object.defineProperty(page, "defaultView", { value: window });
	Object.defineProperty(page, "readyState", { value: "complete" });
	Object.defineProperty(iframe.element, "contentDocument", {
		configurable: true,
		value: page
	});
	Object.defineProperty(iframe.element, "contentWindow", {
		configurable: true,
		value: window
	});

	await iframe.trigger("load");

	return window;
}

/**
 * Fires the load event of an iframe with a cross-origin page,
 * which hides its document and denies access to its window
 */
async function foreign(wrapper: ReturnType<typeof mount>, index: number) {
	const iframe = wrapper.findAll("iframe")[index];
	const window = new Proxy(
		{},
		{
			get() {
				throw new DOMException("Blocked a cross-origin frame", "SecurityError");
			}
		}
	);

	Object.defineProperty(iframe.element, "contentDocument", {
		configurable: true,
		value: null
	});
	Object.defineProperty(iframe.element, "contentWindow", {
		configurable: true,
		value: window
	});

	await iframe.trigger("load");
}

/**
 * Sizes the component, as the resize observer reports it
 */
async function measure(wrapper: ReturnType<typeof mount>, width: number) {
	wrapper.element.dispatchEvent(
		new CustomEvent("resize", { detail: { width } })
	);
	await wrapper.vm.$nextTick();
}

describe("k-iframe", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-iframe");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders a shown and a hidden iframe", () => {
			const iframes = mount().findAll("iframe");
			expect(iframes).toHaveLength(2);
			expect(iframes[0].attributes("inert")).toBeUndefined();
			expect(iframes[1].attributes("inert")).toBeDefined();
		});
	});

	// props
	describe("src prop", () => {
		it("shows the page", () => {
			const [iframe] = mount().findAll("iframe");
			expect(iframe.attributes("src")).toBe("https://getkirby.com/test");
		});

		it("resolves the URL like the iframe does", () => {
			// so that showing it again doesn't load it twice
			const iframe = mount({ src: "https://getkirby.com" }).find("iframe");
			expect(iframe.attributes("src")).toBe("https://getkirby.com/");
		});
	});

	describe("title prop", () => {
		it("titles both iframes", () => {
			const iframes = mount({ title: "Preview" }).findAll("iframe");
			expect(iframes.map((iframe) => iframe.attributes("title"))).toStrictEqual(
				["Preview", "Preview"]
			);
		});
	});

	// computed
	describe("scale computed", () => {
		it("shows the page at full size without a viewport", async () => {
			const wrapper = mount();
			await measure(wrapper, 720);
			expect(wrapper.element.style.getPropertyValue("--iframe-scale")).toBe(
				"1"
			);
		});

		it("shows the page at full size until it is measured", () => {
			const wrapper = mount({ viewport: 1440 });
			expect(wrapper.element.style.getPropertyValue("--iframe-scale")).toBe(
				"1"
			);
		});

		it("scales the viewport down to fit", async () => {
			const wrapper = mount({ viewport: 1440 });
			await measure(wrapper, 720);
			expect(wrapper.element.style.getPropertyValue("--iframe-scale")).toBe(
				"0.5"
			);
		});

		it("doesn't scale the viewport up", async () => {
			const wrapper = mount({ viewport: 390 });
			await measure(wrapper, 720);
			expect(wrapper.element.style.getPropertyValue("--iframe-scale")).toBe(
				"1"
			);
		});
	});

	describe("window computed", () => {
		it("returns the window of the shown page", async () => {
			const wrapper = mount();
			await wrapper.setProps({ src: "https://getkirby.com/notes" });
			const window = await load(wrapper, 1, "https://getkirby.com/notes");
			expect(wrapper.vm.window).toBe(window);
		});
	});

	// watch
	describe("scale watcher", () => {
		it("emits the scale", async () => {
			const wrapper = mount({ viewport: 1440 });
			await measure(wrapper, 720);
			expect(wrapper.emitted("scale")).toStrictEqual([[0.5]]);
		});
	});

	describe("src watcher", () => {
		it("loads the page in the hidden iframe", async () => {
			const wrapper = mount();
			await wrapper.setProps({ src: "https://getkirby.com/notes" });

			const iframes = wrapper.findAll("iframe");
			expect(iframes[1].attributes("src")).toBe("https://getkirby.com/notes");
			expect(iframes[0].attributes("inert")).toBeUndefined();
			expect(wrapper.emitted("loadstart")).toHaveLength(1);
		});
	});

	// lifecycle
	describe("beforeUnmount hook", () => {
		it("stops observing the component", () => {
			const unobserve = vi.spyOn(window.panel.observers.resize, "unobserve");
			const wrapper = mount();
			const element = wrapper.element;
			wrapper.unmount();

			expect(unobserve).toHaveBeenCalledWith(element);
		});
	});

	describe("mounted hook", () => {
		it("observes the component", () => {
			const observe = vi.spyOn(window.panel.observers.resize, "observe");
			const wrapper = mount();

			expect(observe).toHaveBeenCalledWith(wrapper.element);
		});
	});

	// methods
	describe("loadSrc()", () => {
		it("swaps right away to the hidden iframe if it shows the page", async () => {
			const wrapper = mount();
			await load(wrapper, 0, "https://getkirby.com/test");
			await wrapper.setProps({ src: "https://getkirby.com/notes" });
			await load(wrapper, 1, "https://getkirby.com/notes");
			await wrapper.setProps({ src: "https://getkirby.com/test" });

			const iframes = wrapper.findAll("iframe");
			expect(iframes[0].attributes("src")).toBe("https://getkirby.com/test");
			expect(iframes[0].attributes("inert")).toBeUndefined();
			expect(wrapper.emitted("load")).toHaveLength(3);
		});

		it("swaps right away to a page at a URL the browser resolves", async () => {
			// the iframe's src is https://getkirby.com/
			const wrapper = mount({ src: "https://getkirby.com" });
			await load(wrapper, 0, "https://getkirby.com/");
			await wrapper.setProps({ src: "https://getkirby.com/notes" });
			await load(wrapper, 1, "https://getkirby.com/notes");
			await wrapper.setProps({ src: "https://getkirby.com" });

			const iframes = wrapper.findAll("iframe");
			expect(iframes[0].attributes("inert")).toBeUndefined();
			expect(wrapper.emitted("load")).toHaveLength(3);
		});

		it("reloads a cross-origin page in the hidden iframe", async () => {
			const wrapper = mount();
			await foreign(wrapper, 0);
			await wrapper.setProps({ src: "https://getkirby.com/notes" });
			await foreign(wrapper, 1);
			await wrapper.setProps({ src: "https://getkirby.com/test" });

			const iframes = wrapper.findAll("iframe");
			const src = new URL(iframes[0].attributes("src")!);
			expect(src.searchParams.has("_reload")).toBe(true);
			expect(iframes[1].attributes("inert")).toBeUndefined();

			await foreign(wrapper, 0);

			expect(iframes[0].attributes("inert")).toBeUndefined();
		});
	});

	describe("onLoad()", () => {
		it("swaps to the hidden iframe once it is loaded", async () => {
			const wrapper = mount();
			await wrapper.setProps({ src: "https://getkirby.com/notes" });
			await load(wrapper, 1, "https://getkirby.com/notes");

			const iframes = wrapper.findAll("iframe");
			expect(iframes[0].attributes("inert")).toBeDefined();
			expect(iframes[0].attributes("inert")).toBeDefined();
			expect(iframes[1].attributes("inert")).toBeUndefined();
			expect(iframes[1].attributes("inert")).toBeUndefined();
			expect(wrapper.emitted("load")).toStrictEqual([[iframes[1].element]]);
		});

		it("swaps to a cross-origin page once it is loaded", async () => {
			const wrapper = mount();
			await wrapper.setProps({ src: "https://example.com/notes" });
			await foreign(wrapper, 1);

			const iframes = wrapper.findAll("iframe");
			expect(iframes[1].attributes("inert")).toBeUndefined();
			expect(wrapper.emitted("load")).toStrictEqual([[iframes[1].element]]);
		});

		it("ignores the empty hidden iframe", async () => {
			const wrapper = mount();
			await load(wrapper, 1, "about:blank");

			expect(wrapper.findAll("iframe")[0].attributes("inert")).toBeUndefined();
			expect(wrapper.emitted("load")).toBeUndefined();
		});
	});

	describe("reload()", () => {
		it("reloads the page and keeps its scroll position", async () => {
			const wrapper = mount();
			await load(wrapper, 0, "https://getkirby.com/test", 120);

			wrapper.vm.reload();
			await wrapper.vm.$nextTick();

			const iframes = wrapper.findAll("iframe");
			const src = new URL(iframes[1].attributes("src")!);
			expect(src.searchParams.has("_reload")).toBe(true);
			expect(wrapper.emitted("loadstart")).toHaveLength(1);

			const window = await load(wrapper, 1, src.toString());

			expect(window.scrollTo).toHaveBeenCalledWith({
				top: 120,
				behavior: "instant"
			});
			expect(iframes[1].attributes("inert")).toBeUndefined();
		});

		it("reloads a cross-origin page", async () => {
			const wrapper = mount();
			await foreign(wrapper, 0);

			wrapper.vm.reload();
			await wrapper.vm.$nextTick();

			const iframes = wrapper.findAll("iframe");
			const src = new URL(iframes[1].attributes("src")!);
			expect(src.searchParams.has("_reload")).toBe(true);

			await foreign(wrapper, 1);

			expect(iframes[1].attributes("inert")).toBeUndefined();
		});
	});

	describe("restore()", () => {
		it("shows a stored page the hidden iframe still has", async () => {
			const wrapper = mount();
			const window = await load(wrapper, 0, "https://getkirby.com/test");
			await wrapper.setProps({ src: "https://getkirby.com/notes" });
			await load(wrapper, 1, "https://getkirby.com/notes");

			wrapper.vm.restore({ src: "https://getkirby.com/test", scroll: 80 });
			await wrapper.vm.$nextTick();

			const iframes = wrapper.findAll("iframe");
			expect(iframes[0].attributes("inert")).toBeUndefined();
			expect(window.scrollTo).toHaveBeenCalledWith({
				top: 80,
				behavior: "instant"
			});
		});

		it("shows the stored page at its scroll position", async () => {
			const wrapper = mount();
			wrapper.vm.restore({ src: "https://getkirby.com/notes", scroll: 80 });
			await wrapper.vm.$nextTick();

			const iframes = wrapper.findAll("iframe");
			expect(iframes[1].attributes("src")).toBe("https://getkirby.com/notes");
			expect(wrapper.emitted("loadstart")).toHaveLength(1);

			const window = await load(wrapper, 1, "https://getkirby.com/notes");

			expect(window.scrollTo).toHaveBeenCalledWith({
				top: 80,
				behavior: "instant"
			});
			expect(iframes[1].attributes("inert")).toBeUndefined();
		});
	});

	describe("scrollTo()", () => {
		it("scrolls the shown page", async () => {
			const wrapper = mount();
			const window = await load(wrapper, 0, "https://getkirby.com/test");

			wrapper.vm.scrollTo(200);

			expect(window.scrollTo).toHaveBeenCalledWith(0, 200);
		});

		it("ignores a cross-origin page", async () => {
			const wrapper = mount();
			await foreign(wrapper, 0);

			expect(() => wrapper.vm.scrollTo(200)).not.toThrow();
		});
	});

	describe("store()", () => {
		it("returns the URL and scroll position of the shown page", async () => {
			const wrapper = mount();
			await load(wrapper, 0, "https://getkirby.com/test", 120);

			expect(wrapper.vm.store()).toStrictEqual({
				src: "https://getkirby.com/test",
				scroll: 120
			});
		});

		it("returns no scroll position for a cross-origin page", async () => {
			const wrapper = mount();
			await foreign(wrapper, 0);

			expect(wrapper.vm.store()).toStrictEqual({
				src: "https://getkirby.com/test",
				scroll: undefined
			});
		});
	});
});
