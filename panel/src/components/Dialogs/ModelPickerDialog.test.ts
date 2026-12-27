import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Collection from "@/components/Collection/Collection.vue";
import Dialog from "./Dialog.vue";
import ModelPickerDialog from "./ModelPickerDialog.vue";

function mount(props = {}) {
	return vueMount(ModelPickerDialog, {
		props,
		global: { stubs: { "k-collection": true, "k-dialog": true } }
	});
}

describe("k-model-picker-dialog", () => {
	// events
	describe("input event", () => {
		it("emits the selected models", () => {
			const wrapper = mount();
			wrapper.findComponent(Collection).vm.$emit("select", ["page://a"]);
			expect(wrapper.emitted("input")).toStrictEqual([[["page://a"]]]);
		});
	});

	describe("submit event", () => {
		it("submits the models selected on other pages", async () => {
			const page1 = [
				{ id: "a", uuid: "page://a", text: "A" },
				{ id: "b", uuid: "page://b", text: "B" }
			];
			const page2 = [
				{ id: "c", uuid: "page://c", text: "C" },
				{ id: "d", uuid: "page://d", text: "D" }
			];

			const wrapper = mount({ items: page1 });
			wrapper.findComponent(Collection).vm.$emit("select", ["page://a"]);

			await wrapper.setProps({ items: page2 } as never);
			wrapper
				.findComponent(Collection)
				.vm.$emit("select", ["page://a", "page://c"]);

			wrapper.findComponent(Dialog).vm.$emit("submit");

			expect(wrapper.emitted("submit")).toStrictEqual([
				[{ ids: ["page://a", "page://c"], items: [page1[0], page2[0]] }]
			]);
		});
	});
});
