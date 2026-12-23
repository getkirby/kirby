import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import FormDrawer from "./FormDrawer.vue";
import StateDrawer from "./StateDrawer.vue";

function mount() {
	return vueMount(StateDrawer, {
		global: { stubs: { "k-form-drawer": true } }
	});
}

describe("k-state-drawer", () => {
	beforeEach(async () => {
		await window.panel.drawer.close(true);
		await window.panel.drawer.open({
			component: "k-form-drawer",
			id: "a",
			props: { size: "small", value: { title: "A" } }
		});
	});

	// $el
	describe("element", () => {
		it("renders the drawer with its props", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(FormDrawer).props()).toMatchObject({
				current: true,
				size: "small",
				visible: true
			});
		});

		it("adds its class to the one of the drawer", async () => {
			window.panel.drawer.props.class = "test";
			const wrapper = mount();
			expect(wrapper.findComponent(FormDrawer).classes()).toStrictEqual([
				"test",
				"k-state-modal"
			]);
		});

		it("keeps the drawer when its props change", async () => {
			const wrapper = mount();
			const previous = wrapper.findComponent(FormDrawer).element;

			window.panel.drawer.props.size = "large";
			await wrapper.vm.$nextTick();

			const drawer = wrapper.findComponent(FormDrawer);
			expect(drawer.element).toBe(previous);
			expect(drawer.props()).toMatchObject({ size: "large" });
		});

		it("keeps previous drawers below a nested one", async () => {
			const wrapper = mount();
			const previous = wrapper.findComponent(FormDrawer).element;

			await window.panel.drawer.open({ component: "k-form-drawer", id: "b" });
			const nested = wrapper.findAllComponents(FormDrawer);
			expect(nested).toHaveLength(2);
			expect(nested[0].props()).toMatchObject({ current: false });
			expect(nested[1].props()).toMatchObject({ current: true });

			await window.panel.drawer.close();
			await wrapper.vm.$nextTick();

			const drawers = wrapper.findAllComponents(FormDrawer);
			expect(drawers).toHaveLength(1);
			expect(drawers[0].element).toBe(previous);
		});

		it("replaces the drawer", async () => {
			const wrapper = mount();
			const previous = wrapper.findComponent(FormDrawer).element;

			await window.panel.drawer.open({
				component: "k-form-drawer",
				id: "b",
				replace: true
			});

			const drawers = wrapper.findAllComponents(FormDrawer);
			expect(drawers).toHaveLength(1);
			expect(drawers[0].element).not.toBe(previous);
		});
	});

	// events
	describe("input", () => {
		it("updates the current drawer", () => {
			const wrapper = mount();
			wrapper.findComponent(FormDrawer).vm.$emit("input", { title: "B" });
			expect(window.panel.drawer.value).toStrictEqual({ title: "B" });
		});

		it("updates a previous drawer and not the nested one", async () => {
			const input = vi.fn();
			window.panel.drawer.addEventListener("input", input);

			const wrapper = mount();
			const drawer = wrapper.findComponent(FormDrawer);

			await window.panel.drawer.open({
				component: "k-form-drawer",
				id: "b",
				props: { value: { title: "nested" } }
			});

			drawer.vm.$emit("input", { title: "B" });
			expect(window.panel.drawer.value).toStrictEqual({ title: "nested" });
			expect(input).toHaveBeenCalledExactlyOnceWith({ title: "B" });

			await window.panel.drawer.close();
			expect(window.panel.drawer.value).toStrictEqual({ title: "B" });
		});
	});
});
