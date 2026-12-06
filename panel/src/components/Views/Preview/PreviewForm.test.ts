import {
	afterEach,
	beforeEach,
	describe,
	expect,
	it,
	type MockInstance,
	vi
} from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Item from "@/components/Collection/Item.vue";
import FormControls from "@/components/Forms/FormControls.vue";
import ModelForm from "@/components/Forms/ModelForm.vue";
import PreviewForm from "./PreviewForm.vue";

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
		attachTo: document.body
	});
}

/**
 * Renders a field item with a link into the form,
 * like the model list fields of the form do
 */
function item(wrapper: ReturnType<typeof mount>, link: string) {
	const field = vueMount(Item, { props: { link, text: "Child" } });

	wrapper.find(".k-preview-form-body").element.append(field.element);

	return field.find(".k-item-title > .k-link");
}

describe("k-preview-form", () => {
	beforeEach(() => {
		window.panel.view.path = "/pages/test";
	});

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

	// events
	describe("click event", () => {
		let go: MockInstance;

		// the Panel runs at `/panel/`
		beforeEach(() => {
			const base = document.createElement("base");
			base.href = "https://getkirby.com/panel/";
			document.head.append(base);

			go = vi
				.spyOn(window.panel.view, "open")
				.mockResolvedValue(window.panel.view.state());
		});

		afterEach(() => {
			document.querySelector("base")?.remove();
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

	describe("discard event", () => {
		it("passes on the discard of the form controls", () => {
			const wrapper = mount();
			wrapper.findComponent(FormControls).vm.$emit("discard");
			expect(wrapper.emitted("discard")).toHaveLength(1);
		});
	});

	describe("input event", () => {
		it("passes on the input of the form", () => {
			const wrapper = mount();
			wrapper.findComponent(ModelForm).vm.$emit("input");
			expect(wrapper.emitted("input")).toHaveLength(1);
		});
	});

	describe("submit event", () => {
		it("passes on the submit of the form and its controls", () => {
			const wrapper = mount();

			wrapper.findComponent(ModelForm).vm.$emit("submit");
			wrapper.findComponent(FormControls).vm.$emit("submit");

			expect(wrapper.emitted("submit")).toHaveLength(2);
		});
	});
});
