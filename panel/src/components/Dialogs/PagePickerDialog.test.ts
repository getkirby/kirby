import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import ModelPickerDialog from "./ModelPickerDialog.vue";
import PagePickerDialog from "./PagePickerDialog.vue";

function mount(props = {}) {
	return vueMount(PagePickerDialog, {
		props,
		global: { stubs: { "k-model-picker-dialog": true } }
	});
}

describe("k-page-picker-dialog", () => {
	// events
	describe("input event", () => {
		it("emits the selected pages", () => {
			const wrapper = mount();
			wrapper.findComponent(ModelPickerDialog).vm.$emit("input", ["page://a"]);
			expect(wrapper.emitted("input")).toStrictEqual([[["page://a"]]]);
		});
	});
});
