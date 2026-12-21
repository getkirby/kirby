import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Icon from "@/components/Misc/Icon.vue";
import Iframe from "@/components/Misc/Iframe.vue";
import PreviewBrowser from "./PreviewBrowser.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(PreviewBrowser, {
		props: {
			src: "https://getkirby.com/test",
			...props
		},
		attrs
	});
}

/**
 * Puts the site and its Panel at the given URL
 */
function site(url: string) {
	window.panel.urls.panel = url + "/panel";
	window.panel.urls.site = url;
}

function anchor(href: string) {
	const link = document.createElement("a");
	link.href = href;
	return link;
}

/**
 * Simulates a click on a link inside the iframe
 */
function click(wrapper: ReturnType<typeof mount>, link: HTMLAnchorElement) {
	const event = {
		preventDefault: vi.fn(),
		target: { closest: () => link }
	};

	wrapper.vm.onClick(event);

	return event;
}

/**
 * Fires the load event of k-iframe with a fake page at the given URL
 */
async function load(wrapper: ReturnType<typeof mount>, url: string, html = "") {
	const page = document.implementation.createHTMLDocument();
	page.body.innerHTML = html;

	Object.defineProperty(page, "URL", { value: url });

	wrapper.findComponent(Iframe).vm.$emit("load", {
		contentDocument: page,
		src: wrapper.props("src")
	});
	await wrapper.vm.$nextTick();

	return page;
}

describe("k-preview-browser", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-preview-browser");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("size prop", () => {
		it("shows the icon, label and viewport of the size in the footer", () => {
			const wrapper = mount({
				size: { icon: "display", label: "Desktop" },
				viewport: 1440
			});
			const footer = wrapper.find(".k-preview-browser-footer");

			expect(footer.findComponent(Icon).props()).toMatchObject({
				type: "display"
			});
			expect(footer.find(".k-preview-headline").text()).toBe("Desktop: 1440px");
		});

		it("shows the width of the frame for a size without viewport", async () => {
			const wrapper = mount({
				size: { icon: "expand-horizontal", label: "Responsive" }
			});
			const event = new CustomEvent("resize", { detail: { width: 1123.4 } });

			wrapper.findComponent(Iframe).element.dispatchEvent(event);
			await wrapper.vm.$nextTick();

			expect(wrapper.find(".k-preview-browser-footer").text()).toBe(
				"Responsive: 1123px"
			);
		});

		it("shows no footer without size", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-preview-browser-footer").exists()).toBe(false);
		});
	});

	describe("viewport prop", () => {
		it("renders the page at the viewport width", () => {
			const wrapper = mount({ viewport: 1440 });
			expect(wrapper.findComponent(Iframe).props("viewport")).toBe(1440);
		});

		it("shows no scale without viewport", () => {
			const wrapper = mount({ size: { icon: "expand-horizontal" } });
			expect(wrapper.find(".k-preview-browser-scale").exists()).toBe(false);
		});

		it("shows the scale of the viewport, 100% too", async () => {
			const wrapper = mount({ size: { icon: "display" }, viewport: 1440 });
			const scale = () => wrapper.find(".k-preview-browser-scale");

			expect(scale().text()).toBe("100%");

			wrapper.findComponent(Iframe).vm.$emit("scale", 0.5);
			await wrapper.vm.$nextTick();

			expect(scale().text()).toBe("50%");
		});

		it("lets the scale fit the size", async () => {
			const wrapper = mount({
				isFitted: false,
				size: { icon: "display" },
				viewport: 1440
			});
			wrapper.findComponent(Iframe).vm.$emit("scale", 0.5);
			await wrapper.vm.$nextTick();

			const scale = wrapper.find(".k-preview-browser-scale");
			expect(scale.element.tagName).toBe("BUTTON");
			expect(scale.attributes("title")).toBe("preview.browser.fit");

			await scale.trigger("click");
			expect(wrapper.emitted("fit")).toHaveLength(1);
		});

		it("shows the scale as text at 100%", () => {
			const wrapper = mount({
				isFitted: false,
				size: { icon: "display" },
				viewport: 1440
			});
			const scale = wrapper.find(".k-preview-browser-scale");

			expect(scale.element.tagName).toBe("P");
		});

		it("shows the scale of a fitted browser as text", async () => {
			const wrapper = mount({ size: { icon: "display" }, viewport: 1440 });

			wrapper.findComponent(Iframe).vm.$emit("scale", 0.5);
			await wrapper.vm.$nextTick();

			const scale = wrapper.find(".k-preview-browser-scale");
			expect(scale.element.tagName).toBe("P");
		});
	});

	// methods
	describe("activeIframe()", () => {
		it("returns the shown iframe", async () => {
			const wrapper = mount();
			const iframe = wrapper.findComponent(Iframe);
			await iframe.setData({ active: 1 });

			expect(wrapper.vm.activeIframe()).toBe(iframe.vm.iframe(1));
		});
	});

	describe("addReloadParam()", () => {
		it("adds a reload param to the URL", () => {
			const { vm } = mount();
			const url = new URL(vm.addReloadParam("https://getkirby.com/test?a=b"));

			expect(url.searchParams.get("a")).toBe("b");
			expect(url.searchParams.has("_reload")).toBe(true);
		});
	});

	describe("getIframe()", () => {
		it("returns the iframe by index", () => {
			const wrapper = mount();
			const iframe = wrapper.findComponent(Iframe);

			expect(wrapper.vm.getIframe(0)).toBe(iframe.vm.iframe(0));
			expect(wrapper.vm.getIframe(1)).toBe(iframe.vm.iframe(1));
		});
	});

	describe("isPanelLink()", () => {
		it("accepts the Panel and paths inside it", () => {
			site("https://getkirby.com/demo");
			const { vm } = mount();

			expect(vm.isPanelLink(anchor("https://getkirby.com/demo/panel"))).toBe(
				true
			);
			expect(
				vm.isPanelLink(anchor("https://getkirby.com/demo/panel/pages/notes"))
			).toBe(true);
		});

		it("rejects paths that only start like the Panel path", () => {
			site("https://getkirby.com/demo");
			const { vm } = mount();

			expect(vm.isPanelLink(anchor("https://getkirby.com/demo/panel-2"))).toBe(
				false
			);
		});

		it("resolves a relative Panel URL", () => {
			site("/demo");
			const { vm } = mount();

			expect(
				vm.isPanelLink(anchor(location.origin + "/demo/panel/pages/notes"))
			).toBe(true);
			expect(vm.isPanelLink(anchor(location.origin + "/demo/notes"))).toBe(
				false
			);
		});
	});

	describe("isSiteLink()", () => {
		it("accepts all paths for a site in the root", () => {
			site("https://getkirby.com");
			const { vm } = mount();

			expect(vm.isSiteLink(anchor("https://getkirby.com"))).toBe(true);
			expect(vm.isSiteLink(anchor("https://getkirby.com/notes"))).toBe(true);
		});

		it("accepts paths inside the subfolder", () => {
			site("https://getkirby.com/demo");
			const { vm } = mount();

			expect(vm.isSiteLink(anchor("https://getkirby.com/demo"))).toBe(true);
			expect(vm.isSiteLink(anchor("https://getkirby.com/demo/"))).toBe(true);
			expect(vm.isSiteLink(anchor("https://getkirby.com/demo/notes"))).toBe(
				true
			);
		});

		it("rejects paths outside the subfolder", () => {
			site("https://getkirby.com/demo");
			const { vm } = mount();

			expect(vm.isSiteLink(anchor("https://getkirby.com"))).toBe(false);
			expect(vm.isSiteLink(anchor("https://getkirby.com/notes"))).toBe(false);
			expect(vm.isSiteLink(anchor("https://getkirby.com/demo-2"))).toBe(false);
		});

		it("rejects other origins", () => {
			site("https://getkirby.com");
			const { vm } = mount();

			expect(vm.isSiteLink(anchor("https://example.com"))).toBe(false);
			expect(vm.isSiteLink(anchor("https://getkirby.com.example.com"))).toBe(
				false
			);
		});

		it("resolves a relative site URL", () => {
			site("/demo");
			const { vm } = mount();

			expect(vm.isSiteLink(anchor(location.origin + "/demo/notes"))).toBe(true);
			expect(vm.isSiteLink(anchor(location.origin + "/notes"))).toBe(false);
		});
	});

	describe("loadSrc()", () => {
		it("loads the URL in k-iframe", () => {
			const wrapper = mount();
			const loadSrc = vi.spyOn(wrapper.findComponent(Iframe).vm, "loadSrc");
			wrapper.vm.loadSrc("https://getkirby.com/notes");

			expect(loadSrc).toHaveBeenCalledWith("https://getkirby.com/notes", {
				force: false
			});
		});

		it("forces a reload", () => {
			const wrapper = mount();
			const loadSrc = vi.spyOn(wrapper.findComponent(Iframe).vm, "loadSrc");
			wrapper.vm.loadSrc("https://getkirby.com/test", { force: true });

			expect(loadSrc).toHaveBeenCalledWith("https://getkirby.com/test", {
				force: true
			});
		});
	});

	describe("onClick()", () => {
		it("navigates for links inside the subfolder", () => {
			site("https://getkirby.com/demo");
			const wrapper = mount();
			const link = anchor("https://getkirby.com/demo/notes");
			const event = click(wrapper, link);

			expect(event.preventDefault).toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toStrictEqual([
				[{ view: link.href }]
			]);
		});

		it("only navigates the browser when pinned", () => {
			site("https://getkirby.com/demo");
			const wrapper = mount({ isPinned: true });
			const link = anchor("https://getkirby.com/demo/notes");

			click(wrapper, link);

			expect(wrapper.emitted("navigate")).toStrictEqual([
				[{ browser: link.href }]
			]);
		});

		it("opens links outside the subfolder in a new tab", () => {
			site("https://getkirby.com/demo");
			const wrapper = mount();
			const link = anchor("https://getkirby.com/notes");
			const event = click(wrapper, link);

			expect(link.target).toBe("_blank");
			expect(event.preventDefault).not.toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("opens Panel links in a new tab", () => {
			site("https://getkirby.com/demo");
			const wrapper = mount();
			const link = anchor("https://getkirby.com/demo/panel/pages/notes");
			const event = click(wrapper, link);

			expect(link.target).toBe("_blank");
			expect(event.preventDefault).not.toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("opens Panel links in a new tab for a relative Panel URL", () => {
			site("/demo");
			const wrapper = mount();
			const link = anchor(location.origin + "/demo/panel/pages/notes");
			const event = click(wrapper, link);

			expect(link.target).toBe("_blank");
			expect(event.preventDefault).not.toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("navigates for pages that only start like the Panel path", () => {
			site("https://getkirby.com/demo");
			const wrapper = mount();
			const link = anchor("https://getkirby.com/demo/panel-2");
			const event = click(wrapper, link);

			expect(link.target).toBe("");
			expect(event.preventDefault).toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toStrictEqual([
				[{ view: link.href }]
			]);
		});
	});

	describe("onLoad()", () => {
		it("stops loading once the page is shown", async () => {
			site("https://getkirby.com");
			const wrapper = mount({ label: "Changes" });
			wrapper.findComponent(Iframe).vm.$emit("loadstart");
			await wrapper.vm.$nextTick();

			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "loader"
			});

			await load(wrapper, "https://getkirby.com/test");

			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "git-branch"
			});
		});

		it("navigates the browser after a redirect", async () => {
			site("https://getkirby.com");
			const wrapper = mount({
				src: "https://getkirby.com/notes?_token=a&_version=changes"
			});

			await load(wrapper, "https://getkirby.com/blog?_token=a");

			expect(wrapper.emitted("navigate")).toStrictEqual([
				[{ browser: new URL("https://getkirby.com/blog?_token=a") }]
			]);
		});

		it("keeps a redirect with the preview params", async () => {
			site("https://getkirby.com");
			const wrapper = mount({
				src: "https://getkirby.com/notes?_token=a&_version=changes"
			});

			await load(
				wrapper,
				"https://getkirby.com/blog?_token=a&_version=changes"
			);

			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("handles a click on a link of the page once", async () => {
			site("https://getkirby.com");
			const wrapper = mount();
			const page = await load(
				wrapper,
				"https://getkirby.com/test",
				'<a href="https://getkirby.com/notes">Notes</a>'
			);

			page.querySelector("a")!.click();

			expect(wrapper.emitted("navigate")).toStrictEqual([
				[{ view: "https://getkirby.com/notes" }]
			]);
		});

		it("handles clicks on links added after the load", async () => {
			site("https://getkirby.com");
			const wrapper = mount();
			const page = await load(wrapper, "https://getkirby.com/test");
			const link = page.createElement("a");
			link.href = "https://getkirby.com/notes";
			page.body.append(link);

			link.click();

			expect(wrapper.emitted("navigate")).toStrictEqual([
				[{ view: "https://getkirby.com/notes" }]
			]);
		});

		it("handles clicks on links that stop propagation", async () => {
			site("https://getkirby.com");
			const wrapper = mount();
			const page = await load(
				wrapper,
				"https://getkirby.com/test",
				'<nav><a href="https://getkirby.com/notes">Notes</a></nav>'
			);

			page
				.querySelector("nav")!
				.addEventListener("click", (e) => e.stopPropagation());
			page.querySelector("a")!.click();

			expect(wrapper.emitted("navigate")).toStrictEqual([
				[{ view: "https://getkirby.com/notes" }]
			]);
		});

		it("stops loading for a cross-origin page", async () => {
			site("https://getkirby.com");
			const wrapper = mount({ label: "Changes" });
			const iframe = wrapper.findComponent(Iframe);

			iframe.vm.$emit("loadstart");
			iframe.vm.$emit("load", {
				contentDocument: null,
				src: "https://example.com/notes"
			});
			await wrapper.vm.$nextTick();

			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "git-branch"
			});
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("emits the scroll event of the page", async () => {
			site("https://getkirby.com");
			const wrapper = mount();
			const page = await load(wrapper, "https://getkirby.com/test");
			const event = new Event("scroll");

			page.dispatchEvent(event);

			expect(wrapper.emitted("scroll")).toStrictEqual([[event]]);
		});
	});

	describe("restore()", () => {
		it("keeps the page of the view unless pinned", () => {
			const wrapper = mount();
			const restore = vi.spyOn(wrapper.findComponent(Iframe).vm, "restore");
			wrapper.vm.restore({ src: "https://getkirby.com/notes", scroll: 80 });

			expect(restore).not.toHaveBeenCalled();
		});

		it("shows the stored page when pinned", () => {
			const wrapper = mount({ isPinned: true });
			const restore = vi.spyOn(wrapper.findComponent(Iframe).vm, "restore");
			wrapper.vm.restore({ src: "https://getkirby.com/notes", scroll: 80 });

			expect(restore).toHaveBeenCalledWith({
				src: "https://getkirby.com/notes",
				scroll: 80
			});
		});
	});
});
