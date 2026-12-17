import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import SlugInput from "../Input/SlugInput.vue";
import SlugField from "./SlugField.vue";

const wizard = { field: "Title", text: "From title" };

function mount(props = {}, attrs = {}) {
	return vueMount(SlugField, {
		props,
		attrs
	});
}

describe("k-slug-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-slug-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a slug k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "slug"
			});
		});
	});

	// props
	describe("icon prop", () => {
		it("defaults to url", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				icon: "url"
			});
		});

		it("passes the icon to the k-input", () => {
			const wrapper = mount({ icon: "page" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				icon: "page"
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "slug" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "slug"
			});
			expect(wrapper.findComponent(SlugInput).props()).toMatchObject({
				id: "slug"
			});
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "hello-world" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "hello-world"
			});
		});
	});

	describe("wizard prop", () => {
		it("renders no wizard button by default", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("renders a wizard button with the text", () => {
			const wrapper = mount({ wizard });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "sparkling",
				text: "From title"
			});
		});

		it("renders no wizard button when disabled", () => {
			const wrapper = mount({ disabled: true, wizard });
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("renders no wizard button without text", () => {
			const wrapper = mount({ wizard: { field: "title" } });
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});

		it("fills in the wizard field on click", async () => {
			const wrapper = mount({ formData: { title: "Hello World" }, wizard });
			await wrapper.findComponent(Button).trigger("click");
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "Hello World"
			});
		});
	});

	// computed
	describe("preview computed", () => {
		it("prefers the help text", () => {
			const wrapper = mount({ help: "Some help", path: "/blog/" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				help: "Some help"
			});
		});

		it("adds the value to the path", () => {
			const wrapper = mount({ path: "/blog/", value: "hello-world" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				help: "/blog/hello-world"
			});
		});

		it("is null without help and path", () => {
			const wrapper = mount({ value: "hello-world" });
			expect(wrapper.vm.preview).toBe(null);
		});

		it("shows the path without value", () => {
			const wrapper = mount({ path: "/blog/" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				help: "/blog/"
			});
		});
	});

	// watch
	describe("value watcher", () => {
		it("passes a new value to the k-input", async () => {
			const wrapper = mount({ value: "hello" });
			await wrapper.setProps({ value: "hello-world" } as never);
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "hello-world"
			});
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the k-input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(Input).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("onWizard()", () => {
		it("passes the value of the wizard field to the k-input", async () => {
			const wrapper = mount({ formData: { title: "Hello World" }, wizard });
			wrapper.vm.onWizard();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "Hello World"
			});
		});

		it("keeps the value for an empty wizard field", async () => {
			const wrapper = mount({
				formData: { title: "" },
				value: "hello",
				wizard
			});
			wrapper.vm.onWizard();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "hello"
			});
		});

		it("keeps the value without wizard field", async () => {
			const wrapper = mount({
				formData: { title: "Hello World" },
				value: "hello",
				wizard: { text: "From title" }
			});
			wrapper.vm.onWizard();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "hello"
			});
		});

		it("keeps the value when disabled", async () => {
			const wrapper = mount({
				disabled: true,
				formData: { title: "Hello World" },
				value: "hello",
				wizard
			});
			wrapper.vm.onWizard();
			await wrapper.vm.$nextTick();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "hello"
			});
		});
	});

	// events
	describe("input event", () => {
		it("emits the value of the k-input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", "hello-world");
			expect(wrapper.emitted("input")).toStrictEqual([["hello-world"]]);
		});
	});
});
