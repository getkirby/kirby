import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import FileBrowser from "@/components/Navigation/FileBrowser.vue";
import PageTree from "@/components/Navigation/PageTree.vue";
import Field from "../Field.vue";
import TelInput from "../Input/TelInput.vue";
import TextInput from "../Input/TextInput.vue";
import UrlInput from "../Input/UrlInput.vue";
import Preview from "../Previews/LinkFieldPreview.vue";
import LinkField from "./LinkField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(LinkField, {
		props,
		attrs,
		attachTo: document.body,
		global: {
			stubs: {
				"k-dropdown": true,
				"k-file-browser": true,
				"k-link-field-preview": true,
				"k-page-tree": true
			}
		}
	});
}

function toggle(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(Button);
}

function types(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(Dropdown).props("options") as {
		click: () => void;
		current: boolean;
		icon: string;
	}[];
}

describe("k-link-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-link-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("disabled prop", () => {
		it("disables the type toggle and the input", () => {
			const wrapper = mount({ disabled: true });
			expect(toggle(wrapper).props()).toMatchObject({
				disabled: true,
				dropdown: false
			});
			expect(wrapper.findComponent(UrlInput).props()).toMatchObject({
				disabled: true
			});
		});

		it("keeps a page from being removed", () => {
			const wrapper = mount({ disabled: true, value: "page://a" });
			expect(wrapper.findComponent(Preview).props("removable")).toBe(false);
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the input", () => {
			const wrapper = mount({ id: "link" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "link"
			});
			expect(wrapper.findComponent(UrlInput).props()).toMatchObject({
				id: "link"
			});
		});
	});

	describe("options prop", () => {
		it("offers all link types by default", () => {
			const wrapper = mount();
			expect(
				types(wrapper).map((type: { icon: string }) => type.icon)
			).toStrictEqual([
				"url",
				"page",
				"file",
				"email",
				"phone",
				"anchor",
				"title"
			]);
		});

		it("offers only the given link types", () => {
			const wrapper = mount({ options: ["email", "url"] });
			expect(
				types(wrapper).map((type: { icon: string }) => type.icon)
			).toStrictEqual(["email", "url"]);
		});

		it("offers no dropdown for a single link type", () => {
			const wrapper = mount({ options: ["url"] });
			expect(toggle(wrapper).props()).toMatchObject({ dropdown: false });
		});
	});

	describe("required prop", () => {
		it("requires the input", () => {
			const wrapper = mount({ required: true });
			expect(wrapper.findComponent(UrlInput).props()).toMatchObject({
				required: true
			});
		});
	});

	describe("value prop", () => {
		it("shows a URL in the URL input", () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			expect(toggle(wrapper).props()).toMatchObject({ icon: "url" });
			expect(wrapper.findComponent(UrlInput).props()).toMatchObject({
				value: "https://getkirby.com"
			});
		});

		it("shows an email without its prefix", () => {
			const wrapper = mount({ value: "mailto:mail@getkirby.com" });
			expect(toggle(wrapper).props()).toMatchObject({ icon: "email" });
			expect(wrapper.findComponent(TextInput).props()).toMatchObject({
				value: "mail@getkirby.com"
			});
		});

		it("checks an email with the pattern of its type", () => {
			const wrapper = mount({
				value: "mailto:mail@getkirby.com?subject=Hello"
			});
			expect(wrapper.findComponent(TextInput).props()).toMatchObject({
				pattern: "[^\\s,?]+@[^\\s,?]+\\.[^\\s,?]+(\\?.*)?",
				value: "mail@getkirby.com?subject=Hello"
			});
		});

		it("checks a phone number with the pattern of its type", () => {
			const wrapper = mount({ value: "tel:+4930123" });
			expect(wrapper.findComponent(TelInput).props()).toMatchObject({
				pattern: "[+]{0,1}[0-9]+",
				value: "+4930123"
			});
		});

		it("shows a page as preview", () => {
			const wrapper = mount({ value: "page://a" });
			expect(wrapper.findComponent(Preview).props()).toMatchObject({
				removable: true,
				type: "page",
				value: "page://a"
			});
			expect(wrapper.find("input").exists()).toBe(false);
		});

		it("starts with the first link type without value", () => {
			const wrapper = mount({ options: ["email", "url"] });
			expect(wrapper.findComponent(TextInput).props()).toMatchObject({
				value: ""
			});
		});
	});

	// computed
	describe("activeTypesOptions computed", () => {
		it("marks the current link type", () => {
			const wrapper = mount({ value: "mailto:mail@getkirby.com" });
			const current = types(wrapper).filter(
				(type: { current: boolean }) => type.current
			);
			expect(current.map((type: { icon: string }) => type.icon)).toStrictEqual([
				"email"
			]);
		});

		it("switches the link type on click", async () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			types(wrapper)[3].click();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(TextInput).exists()).toBe(true);
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
		});
	});

	describe("currentType computed", () => {
		it("falls back to the first link type", () => {
			const wrapper = mount({ options: ["url"], value: "mailto:a@b.de" });
			expect(wrapper.vm.currentType.id).toBe("url");
		});
	});

	// watch
	describe("value watcher", () => {
		it("shows a new value from outside", async () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			await wrapper.setProps({ value: "mailto:mail@getkirby.com" } as never);
			expect(wrapper.findComponent(TextInput).props()).toMatchObject({
				value: "mail@getkirby.com"
			});
		});

		it("keeps the link type when its own value comes back", async () => {
			const wrapper = mount();
			await wrapper.vm.switchType("custom");
			wrapper.vm.onInput("https://getkirby.com");
			await wrapper.setProps({ value: "https://getkirby.com" } as never);
			expect(wrapper.vm.currentType.id).toBe("custom");
		});

		it("resets to the first link type for an empty value", async () => {
			const wrapper = mount({ value: "mailto:mail@getkirby.com" });
			await wrapper.setProps({ value: "" } as never);
			expect(wrapper.findComponent(UrlInput).props()).toMatchObject({
				value: ""
			});
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		it("listens to clicks until unmounted", () => {
			const on = vi.spyOn(window.panel.events, "on");
			const off = vi.spyOn(window.panel.events, "off");
			const wrapper = mount();
			const handler = wrapper.vm.onOutsideClick;
			expect(on).toHaveBeenCalledWith("click", handler);
			wrapper.unmount();
			expect(off).toHaveBeenCalledWith("click", handler);
		});
	});

	// methods
	describe("clear()", () => {
		it("empties the input and emits an empty value", async () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			wrapper.vm.clear();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(UrlInput).props()).toMatchObject({
				value: ""
			});
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
		});
	});

	describe("focus()", () => {
		it("focuses the input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(UrlInput).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});

		it("does nothing for a page", () => {
			const wrapper = mount({ value: "page://a" });
			expect(() => wrapper.vm.focus()).not.toThrow();
		});
	});

	describe("onInput()", () => {
		it("emits the value of the link type", () => {
			const wrapper = mount({ value: "mailto:a@b.de" });
			wrapper.vm.onInput(" mail@getkirby.com ");
			expect(wrapper.emitted("input")).toStrictEqual([
				["mailto:mail@getkirby.com"]
			]);
		});

		it("emits an empty value for an empty link", () => {
			const wrapper = mount({ value: "mailto:a@b.de" });
			wrapper.vm.onInput("  ");
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
		});
	});

	describe("onOutsideClick()", () => {
		it("closes the browser for a click outside", async () => {
			const wrapper = mount({ value: "page://a" });
			wrapper.vm.toggle();
			wrapper.vm.onOutsideClick({ target: document.body });
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(PageTree).exists()).toBe(false);
		});

		it("keeps the browser open for a click inside", async () => {
			const wrapper = mount({ value: "page://a" });
			wrapper.vm.toggle();
			wrapper.vm.onOutsideClick({ target: wrapper.element });
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(PageTree).exists()).toBe(true);
		});
	});

	describe("removeModel()", () => {
		it("clears the value and closes the browser", async () => {
			const wrapper = mount({ value: "page://a" });
			wrapper.vm.toggle();
			wrapper.vm.removeModel();
			await wrapper.vm.$nextTick();
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
			expect(wrapper.findComponent(PageTree).exists()).toBe(false);
		});

		it("does nothing when disabled", () => {
			const wrapper = mount({ disabled: true, value: "page://a" });
			wrapper.vm.removeModel();
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});

	describe("selectModel()", () => {
		it("emits the UUID of the model", () => {
			const wrapper = mount({ value: "page://a" });
			wrapper.vm.selectModel({ url: "/b", uuid: "page://b" });
			expect(wrapper.emitted("input")).toStrictEqual([["page://b"]]);
		});

		it("links the URL of a model without UUID", async () => {
			const wrapper = mount({ value: "page://a" });
			wrapper.vm.selectModel({ url: "https://getkirby.com/b" });
			await wrapper.vm.$nextTick();
			expect(wrapper.emitted("input")).toStrictEqual([
				[""],
				["https://getkirby.com/b"]
			]);
			expect(wrapper.findComponent(UrlInput).exists()).toBe(true);
		});

		it("does nothing when disabled", () => {
			const wrapper = mount({ disabled: true, value: "page://a" });
			wrapper.vm.selectModel({ url: "/b", uuid: "page://b" });
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});

	describe("switchType()", () => {
		it("opens the browser for pages", async () => {
			const wrapper = mount();
			await wrapper.vm.switchType("page");
			expect(wrapper.findComponent(PageTree).exists()).toBe(true);
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
		});

		it("focuses the input of another link type", async () => {
			const wrapper = mount();
			await wrapper.vm.switchType("email");
			expect(document.activeElement).toBe(
				wrapper.findComponent(TextInput).element
			);
		});

		it("keeps the value for the current link type", async () => {
			const wrapper = mount({ value: "https://getkirby.com" });
			await wrapper.vm.switchType("url");
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});

	describe("toggle()", () => {
		it("opens and closes the file browser", async () => {
			window.panel.view.props.uuid = "page://current";
			const wrapper = mount({ value: "file://a" });
			wrapper.vm.toggle();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(FileBrowser).props()).toMatchObject({
				opened: "page://current",
				selected: "file://a"
			});
			wrapper.vm.toggle();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(FileBrowser).exists()).toBe(false);
		});

		it("keeps the browser closed when disabled", async () => {
			const wrapper = mount({ disabled: true, value: "file://a" });
			wrapper.vm.toggle();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(FileBrowser).exists()).toBe(false);
		});
	});

	// events
	describe("click event", () => {
		it("opens the link types with the type toggle", async () => {
			const wrapper = mount();
			const open = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await toggle(wrapper).trigger("click");
			expect(open).toHaveBeenCalledOnce();
		});

		it("toggles the browser for a single link type", async () => {
			const wrapper = mount({ options: ["page"] });
			await toggle(wrapper).trigger("click");
			expect(wrapper.findComponent(PageTree).props("current")).toBe("");
		});

		it("toggles the browser with a click on the page", async () => {
			const wrapper = mount({ value: "page://a" });
			await wrapper.find(".k-link-input-model").trigger("click");
			expect(wrapper.findComponent(PageTree).props("current")).toBe("page://a");
		});

		it("keeps the browser closed for a disabled field", async () => {
			const wrapper = mount({ disabled: true, value: "page://a" });
			await wrapper.find(".k-link-input-model").trigger("click");
			expect(wrapper.findComponent(PageTree).exists()).toBe(false);
		});
	});

	describe("input event", () => {
		it("emits the typed link", () => {
			const wrapper = mount();
			wrapper.findComponent(UrlInput).vm.$emit("input", "https://getkirby.com");
			expect(wrapper.emitted("input")).toStrictEqual([
				["https://getkirby.com"]
			]);
		});
	});

	describe("remove event", () => {
		it("clears the selected page", () => {
			const wrapper = mount({ value: "page://a" });
			wrapper.findComponent(Preview).vm.$emit("remove");
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
		});
	});

	describe("select event", () => {
		it("emits the page selected in the tree", async () => {
			const wrapper = mount({ value: "page://a" });
			wrapper.vm.toggle();
			await wrapper.vm.$nextTick();
			wrapper.findComponent(PageTree).vm.$emit("select", { uuid: "page://b" });
			expect(wrapper.emitted("input")).toStrictEqual([["page://b"]]);
		});

		it("emits the file selected in the browser", async () => {
			const wrapper = mount({ value: "file://a" });
			wrapper.vm.toggle();
			await wrapper.vm.$nextTick();
			wrapper
				.findComponent(FileBrowser)
				.vm.$emit("select", { uuid: "file://b" });
			expect(wrapper.emitted("input")).toStrictEqual([["file://b"]]);
		});
	});
});
