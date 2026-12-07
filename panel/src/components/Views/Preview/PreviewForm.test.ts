import { afterEach, beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Item from "@/components/Collection/Item.vue";
import Link from "@/components/Navigation/Link.vue";
import { buildUrl } from "@/helpers/url";
import PreviewForm from "./PreviewForm.vue";

const panel = {
	config: { debug: false },
	view: { path: "/pages/test" }
};

function mount(props = {}, attrs = {}) {
	return vueMount(PreviewForm, {
		props: {
			api: "pages/test",
			blueprint: "default",
			content: {},
			diff: {},
			tab: { name: "main", columns: {} },
			tabs: [{ name: "main" }, { name: "meta" }],
			...props
		},
		attrs,
		attachTo: document.body,
		global: {
			mocks: { $panel: panel }
		}
	});
}

type Link = HTMLAnchorElement & {
	__vue__: { onClick: (event: Event) => void; to?: string };
};

/**
 * Creates a fake field instance with links
 * for the given urls, wrapped in item titles
 */
function loaded(...urls: (string | undefined)[]) {
	const $el = document.createElement("div");
	const links = urls.map((to) => {
		const title = document.createElement("p");
		title.className = "k-item-title";

		const link = document.createElement("a") as Link;
		link.className = "k-link";
		link.__vue__ = { onClick: original, to };

		title.append(link);
		$el.append(title);

		return link;
	});

	return { $el, links };
}

const original = vi.fn();

const go = vi.fn();

/**
 * Renders a field item with a link into the form,
 * like the model list fields of the form do
 */
function item(wrapper: ReturnType<typeof mount>, link: string) {
	const field = vueMount(Item, {
		props: { link, text: "Child" },
		global: {
			components: { "k-link": Link },
			mocks: { $go: go, $url: buildUrl }
		}
	});

	wrapper.find(".k-preview-form-body").element.append(field.element);

	return field.find(".k-item-title > .k-link");
}

describe("k-preview-form", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-preview-form");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// computed
	describe("tabsWithPreviewLinks computed", () => {
		const url = window.location.href;

		afterEach(() => {
			window.history.replaceState(null, "", url);
		});

		it("links each tab to itself", () => {
			const wrapper = mount();
			const links = wrapper.vm.tabsWithPreviewLinks.map(
				(tab: { link: string }) => tab.link
			);

			expect(links).toStrictEqual([
				"/pages/test?tab=main",
				"/pages/test?tab=meta"
			]);
		});

		it("replaces the current tab and keeps the other query", () => {
			window.history.replaceState(null, "", "?view=changes&tab=meta");

			const wrapper = mount();
			const links = wrapper.vm.tabsWithPreviewLinks.map(
				(tab: { link: string }) => tab.link
			);

			expect(links).toStrictEqual([
				"/pages/test?view=changes&tab=main",
				"/pages/test?view=changes&tab=meta"
			]);
		});
	});

	// methods
	describe("fixLinks()", () => {
		it("redirects page links to the preview form", () => {
			const wrapper = mount();
			const { $el, links } = loaded("/pages/test+child");

			wrapper.vm.fixLinks({ $el });

			const event = { preventDefault: vi.fn() };
			links[0].__vue__.onClick(event as unknown as Event);

			expect(event.preventDefault).toHaveBeenCalled();
			expect(original).not.toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toStrictEqual([
				["/pages/test+child/preview/form"]
			]);
		});

		it("redirects all page links of the element", () => {
			const wrapper = mount();
			const { $el, links } = loaded("/pages/a", "/pages/b");

			wrapper.vm.fixLinks({ $el });

			for (const link of links) {
				link.__vue__.onClick({ preventDefault: vi.fn() } as unknown as Event);
			}

			expect(wrapper.emitted("navigate")).toStrictEqual([
				["/pages/a/preview/form"],
				["/pages/b/preview/form"]
			]);
		});

		it("redirects clicks on the rendered item title link", async () => {
			const wrapper = mount();
			const go = vi.fn();
			const field = vueMount(Item, {
				props: { link: "/pages/test+child", text: "Child" },
				global: {
					components: { "k-link": Link },
					mocks: {
						$go: go,
						$url: (path: string) => buildUrl(path, {}, "https://getkirby.com")
					},
					// same as the Panel's mixin in `src/index.ts`
					mixins: [
						{
							mounted() {
								this.$el.__vue__ = this;
							}
						}
					]
				}
			});

			wrapper.vm.fixLinks(field.vm);
			await field.find(".k-item-title > .k-link").trigger("click");

			expect(go).not.toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toStrictEqual([
				["/pages/test+child/preview/form"]
			]);
		});

		it("keeps links that don't point to a page view", () => {
			const wrapper = mount();
			const { $el, links } = loaded(
				"/pages/test+child/files/test.jpg",
				"/users/test",
				undefined
			);

			wrapper.vm.fixLinks({ $el });

			for (const link of links) {
				expect(link.__vue__.onClick).toBe(original);

				link.__vue__.onClick({ preventDefault: vi.fn() } as unknown as Event);
			}

			expect(original).toHaveBeenCalledTimes(3);
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("ignores links outside of item titles", () => {
			const wrapper = mount();
			const { $el, links } = loaded("/pages/test+child");

			// move the link out of the item title
			$el.append(links[0]);

			wrapper.vm.fixLinks({ $el });

			expect(links[0].__vue__.onClick).toBe(original);
		});
	});

	// events
	describe("discard event", () => {
		it("passes on the discard of the form controls", async () => {
			const wrapper = mount();
			await wrapper.find("k-form-controls").trigger("discard");
			expect(wrapper.emitted("discard")).toHaveLength(1);
		});
	});

	describe("click event", () => {
		// the Panel runs at `/panel/`
		beforeEach(() => {
			const base = document.createElement("base");
			base.href = "https://getkirby.com/panel/";
			document.head.append(base);
		});

		afterEach(() => {
			document.querySelector("base")?.remove();
			go.mockReset();
		});

		it("opens the preview form for a page link", () => {
			const wrapper = mount();
			const link = item(wrapper, "/pages/test+child");
			expect(link.attributes("href")).toBe(
				"https://getkirby.com/panel/pages/test+child"
			);

			const event = new MouseEvent("click", {
				bubbles: true,
				cancelable: true
			});
			link.element.dispatchEvent(event);

			expect(event.defaultPrevented).toBe(true);
			expect(go).not.toHaveBeenCalled();
			expect(wrapper.emitted("navigate")).toStrictEqual([
				["/pages/test+child/preview/form"]
			]);
		});

		it.each(["altKey", "ctrlKey", "metaKey", "shiftKey"])(
			"keeps page links clicked with %s",
			(key) => {
				const wrapper = mount();
				const link = item(wrapper, "/pages/test+child");

				// read whether the click got prevented, then prevent it
				// so that jsdom doesn't try to open the link
				let prevented: boolean | undefined;
				const body = wrapper.find(".k-preview-form-body").element;
				body.addEventListener("click", (e) => {
					prevented = e.defaultPrevented;
					e.preventDefault();
				});

				link.element.dispatchEvent(
					new MouseEvent("click", {
						bubbles: true,
						cancelable: true,
						[key]: true
					})
				);

				expect(prevented).toBe(false);
				expect(go).not.toHaveBeenCalled();
				expect(wrapper.emitted("navigate")).toBeUndefined();
			}
		);

		it("keeps links that don't point to a page view", async () => {
			const wrapper = mount();

			for (const to of ["/pages/test+child/files/test.jpg", "/users/test"]) {
				await item(wrapper, to).trigger("click");
			}

			expect(go.mock.calls).toStrictEqual([
				["/pages/test+child/files/test.jpg"],
				["/users/test"]
			]);
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("keeps page links outside of item titles", async () => {
			const wrapper = mount();
			const link = item(wrapper, "/pages/test+child");

			// move the link out of the item title
			wrapper.find(".k-preview-form-body").element.append(link.element);
			await link.trigger("click");

			expect(go).toHaveBeenCalledWith("/pages/test+child");
			expect(wrapper.emitted("navigate")).toBeUndefined();
		});

		it("keeps links outside of the Panel", () => {
			const wrapper = mount();
			const title = document.createElement("h3");
			title.className = "k-item-title";
			// same length as the Panel URL, so only the start tells them apart
			title.innerHTML = `<a class="k-link" href="https://getkirby.org/panel/pages/a">A</a>`;
			wrapper.find(".k-preview-form-body").element.append(title);

			const event = new MouseEvent("click", {
				bubbles: true,
				cancelable: true
			});
			title.firstElementChild!.addEventListener("click", (e) =>
				e.preventDefault()
			);
			title.firstElementChild!.dispatchEvent(event);

			expect(wrapper.emitted("navigate")).toBeUndefined();
		});
	});

	describe("input event", () => {
		it("passes on the input of the form", async () => {
			const wrapper = mount();
			await wrapper.find("k-model-form").trigger("input");
			expect(wrapper.emitted("input")).toHaveLength(1);
		});
	});

	describe("submit event", () => {
		it("passes on the submit of the form and its controls", async () => {
			const wrapper = mount();

			await wrapper.find("k-model-form").trigger("submit");
			await wrapper.find("k-form-controls").trigger("submit");

			expect(wrapper.emitted("submit")).toHaveLength(2);
		});
	});
});
