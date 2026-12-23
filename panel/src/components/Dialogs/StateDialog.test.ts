import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import FormDialog from "./FormDialog.vue";
import StateDialog from "./StateDialog.vue";

function mount() {
	return vueMount(StateDialog, {
		global: { stubs: { "k-form-dialog": true } }
	});
}

describe("k-state-dialog", () => {
	beforeEach(async () => {
		await window.panel.dialog.close(true);
		await window.panel.dialog.open({
			component: "k-form-dialog",
			id: "a",
			props: { size: "small", value: { title: "A" } }
		});
	});

	// $el
	describe("element", () => {
		it("renders the dialog with its props", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(FormDialog).props()).toMatchObject({
				size: "small",
				visible: true
			});
		});

		it("adds its class to the one of the dialog", async () => {
			window.panel.dialog.props.class = "test";
			const wrapper = mount();
			expect(wrapper.findComponent(FormDialog).classes()).toStrictEqual([
				"test",
				"k-state-modal"
			]);
		});

		it("keeps the dialog when its props change", async () => {
			const wrapper = mount();
			const previous = wrapper.findComponent(FormDialog).element;

			window.panel.dialog.props.size = "large";
			await wrapper.vm.$nextTick();

			const dialog = wrapper.findComponent(FormDialog);
			expect(dialog.element).toBe(previous);
			expect(dialog.props()).toMatchObject({ size: "large" });
		});

		it("keeps previous dialogs below a nested one", async () => {
			const wrapper = mount();
			const previous = wrapper.findComponent(FormDialog).element;

			await window.panel.dialog.open({ component: "k-form-dialog", id: "b" });
			expect(wrapper.findAllComponents(FormDialog)).toHaveLength(2);

			await window.panel.dialog.close();
			await wrapper.vm.$nextTick();

			const dialogs = wrapper.findAllComponents(FormDialog);
			expect(dialogs).toHaveLength(1);
			expect(dialogs[0].element).toBe(previous);
		});

		it("replaces the dialog", async () => {
			const wrapper = mount();
			const previous = wrapper.findComponent(FormDialog).element;

			await window.panel.dialog.open({
				component: "k-form-dialog",
				id: "b",
				replace: true
			});

			const dialogs = wrapper.findAllComponents(FormDialog);
			expect(dialogs).toHaveLength(1);
			expect(dialogs[0].element).not.toBe(previous);
		});
	});

	// events
	describe("input", () => {
		it("updates the current dialog", () => {
			const wrapper = mount();
			wrapper.findComponent(FormDialog).vm.$emit("input", { title: "B" });
			expect(window.panel.dialog.value).toStrictEqual({ title: "B" });
		});

		it("updates a previous dialog and not the nested one", async () => {
			const input = vi.fn();
			window.panel.dialog.addEventListener("input", input);

			const wrapper = mount();
			const dialog = wrapper.findComponent(FormDialog);

			await window.panel.dialog.open({
				component: "k-form-dialog",
				id: "b",
				props: { value: { title: "nested" } }
			});

			dialog.vm.$emit("input", { title: "B" });
			expect(window.panel.dialog.value).toStrictEqual({ title: "nested" });
			expect(input).toHaveBeenCalledExactlyOnceWith({ title: "B" });

			await window.panel.dialog.close();
			expect(window.panel.dialog.value).toStrictEqual({ title: "B" });
		});
	});
});
