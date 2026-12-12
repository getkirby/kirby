import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Icon from "@/components/Misc/Icon.vue";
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
 * Fires the load event of an iframe with a fake page at the given URL
 */
async function load(
	wrapper: ReturnType<typeof mount>,
	index: number,
	url: string,
	html = ""
) {
	const iframe = wrapper.findAll("iframe")[index];
	const page = document.implementation.createHTMLDocument();
	page.body.innerHTML = html;

	Object.defineProperty(page, "URL", { value: url });
	Object.defineProperty(iframe.element, "contentDocument", { value: page });

	await iframe.trigger("load");

	return page;
}

describe("k-preview-browser", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-preview-browser");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// methods
	describe("activeIframe()", () => {
		it("returns the shown iframe", async () => {
			const wrapper = mount();
			const iframes = wrapper.findAll("iframe");
			expect(wrapper.vm.activeIframe()).toBe(iframes[0].element);

			await wrapper.setProps({ src: "https://getkirby.com/notes" });
			await load(wrapper, 1, "https://getkirby.com/notes");

			expect(wrapper.vm.activeIframe()).toBe(iframes[1].element);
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
			const iframes = wrapper.findAll("iframe");

			expect(wrapper.vm.getIframe(0)).toBe(iframes[0].element);
			expect(wrapper.vm.getIframe(1)).toBe(iframes[1].element);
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
		it("loads the URL in the hidden iframe", async () => {
			const wrapper = mount({ label: "Changes" });
			wrapper.vm.loadSrc("https://getkirby.com/notes");
			await wrapper.vm.$nextTick();

			const iframes = wrapper.findAll("iframe");
			expect(iframes[1].attributes("src")).toBe("https://getkirby.com/notes");
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "loader"
			});
		});

		it("forces a reload", async () => {
			const wrapper = mount();
			wrapper.vm.loadSrc("https://getkirby.com/test", { force: true });
			await wrapper.vm.$nextTick();

			const src = new URL(wrapper.findAll("iframe")[1].attributes("src")!);
			expect(src.pathname).toBe("/test");
			expect(src.searchParams.has("_reload")).toBe(true);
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
		it("swaps to the pending iframe once it is loaded", async () => {
			site("https://getkirby.com");
			const wrapper = mount({ label: "Changes" });
			await wrapper.setProps({ src: "https://getkirby.com/notes" });

			const iframes = wrapper.findAll("iframe");
			expect(iframes[0].attributes("inert")).toBeUndefined();
			expect(iframes[1].attributes("inert")).toBeDefined();
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "loader"
			});

			await load(wrapper, 1, "https://getkirby.com/notes");

			expect(iframes[0].attributes("inert")).toBeDefined();
			expect(iframes[1].attributes("inert")).toBeUndefined();
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "git-branch"
			});
		});

		it("navigates the browser after a redirect", async () => {
			site("https://getkirby.com");
			const wrapper = mount({
				src: "https://getkirby.com/notes?_token=a&_version=changes"
			});

			await load(wrapper, 0, "https://getkirby.com/blog?_token=a");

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
				0,
				"https://getkirby.com/blog?_token=a&_version=changes"
			);

			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("handles a click on a link of the page once", async () => {
			site("https://getkirby.com");
			const wrapper = mount();
			const page = await load(
				wrapper,
				0,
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
			const page = await load(wrapper, 0, "https://getkirby.com/test");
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
				0,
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
			await wrapper.setProps({ src: "https://example.com/notes" });

			const iframe = wrapper.findAll("iframe")[1];
			Object.defineProperty(iframe.element, "contentDocument", { value: null });
			await iframe.trigger("load");

			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "git-branch"
			});
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("emits the scroll event of the page", async () => {
			site("https://getkirby.com");
			const wrapper = mount();
			const page = await load(wrapper, 0, "https://getkirby.com/test");
			const event = new Event("scroll");

			page.dispatchEvent(event);

			expect(wrapper.emitted("scroll")).toStrictEqual([[event]]);
		});
	});

	describe("restore()", () => {
		it("keeps the page of the view unless pinned", async () => {
			const wrapper = mount();
			wrapper.vm.restore({ src: "https://getkirby.com/notes", scroll: 80 });
			await wrapper.vm.$nextTick();

			expect(wrapper.findAll("iframe")[1].attributes("src")).toBeUndefined();
		});

		it("shows the stored page when pinned", async () => {
			const wrapper = mount({ isPinned: true });
			wrapper.vm.restore({ src: "https://getkirby.com/notes", scroll: 80 });
			await wrapper.vm.$nextTick();

			expect(wrapper.findAll("iframe")[1].attributes("src")).toBe(
				"https://getkirby.com/notes"
			);
		});
	});
});
