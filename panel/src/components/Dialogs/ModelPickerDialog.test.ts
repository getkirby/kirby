import { describe, expect, it, vi } from "@test/unit";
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
	// methods
	describe("refresh()", () => {
		it("sends the selection in the body", () => {
			const refresh = vi
				.spyOn(window.panel.dialog, "refresh")
				.mockResolvedValue({} as never);

			const wrapper = mount({
				payload: { parent: "blog" },
				value: ["file://a", "page://b"]
			});
			wrapper.vm.refresh({ page: 2 });

			expect(refresh).toHaveBeenCalledExactlyOnceWith({
				query: { parent: "blog", search: "", page: 2 },
				body: { value: ["/@/file/a", "page://b"] }
			});
		});
	});

	// events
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
