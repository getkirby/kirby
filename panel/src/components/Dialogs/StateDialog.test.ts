import { beforeEach, describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import StateDialog from "./StateDialog.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(StateDialog, {
		props,
		attrs
	});
}

describe("k-state-dialog", () => {
	beforeEach(() => {
		window.panel.dialog.set({
			component: "k-form-dialog",
			id: "a",
			props: { size: "small" }
		});
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, "K-FORM-DIALOG");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders the dialog with its props", () => {
			const wrapper = mount();
			expect(wrapper.attributes("size")).toBe("small");
			expect(wrapper.attributes("visible")).toBe("true");
		});

		it("renders a new dialog for every dialog id", async () => {
			const wrapper = mount();
			const previous = wrapper.element;

			window.panel.dialog.id = "b";
			await wrapper.vm.$nextTick();

			expect(wrapper.element).not.toBe(previous);
		});

		it("keeps the dialog when its props change", async () => {
			const wrapper = mount();
			const previous = wrapper.element;

			window.panel.dialog.props.size = "large";
			await wrapper.vm.$nextTick();

			expect(wrapper.element).toBe(previous);
			expect(wrapper.attributes("size")).toBe("large");
		});
	});
});
