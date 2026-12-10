import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import { reactive } from "vue";
import StateDialog from "./StateDialog.vue";

function panel() {
	return reactive({
		dialog: {
			component: "k-form-dialog",
			id: "a",
			listeners: () => ({}),
			props: { size: "small" }
		}
	});
}

function mount(props = {}, attrs = {}, $panel = panel()) {
	return vueMount(StateDialog, {
		props,
		attrs,
		global: { mocks: { $panel } }
	});
}

describe("k-state-dialog", () => {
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
			const $panel = panel();
			const wrapper = mount({}, {}, $panel);
			const previous = wrapper.element;

			$panel.dialog.id = "b";
			await wrapper.vm.$nextTick();

			expect(wrapper.element).not.toBe(previous);
		});

		it("keeps the dialog when its props change", async () => {
			const $panel = panel();
			const wrapper = mount({}, {}, $panel);
			const previous = wrapper.element;

			$panel.dialog.props.size = "large";
			await wrapper.vm.$nextTick();

			expect(wrapper.element).toBe(previous);
			expect(wrapper.attributes("size")).toBe("large");
		});
	});
});
