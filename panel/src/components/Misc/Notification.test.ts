import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Notification from "./Notification.vue";

const Button = {
	name: "k-button",
	props: ["icon"],
	emits: ["click"],
	template: `<button @click="$emit('click', $event)" />`
};

function mount(props = {}, attrs = {}) {
	return vueMount(Notification, {
		props,
		attrs,
		global: {
			stubs: { "k-button": Button }
		}
	});
}

describe("k-notification", () => {
	beforeEach(() => {
		window.panel.notification.set({
			isOpen: true,
			message: "Saved",
			theme: "positive"
		});
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-notification");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("shows the message in its theme", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-theme")).toBe("positive");
			expect(wrapper.find("p").text()).toBe("Saved");
			expect(wrapper.findComponent(Button).props("icon")).toBe("cancel");
		});

		it("renders nothing without an open notification", () => {
			window.panel.notification.set({ isOpen: false });
			const wrapper = mount();
			expect(wrapper.html()).toBe("<!--v-if-->");
		});

		it("follows the notification", async () => {
			window.panel.notification.set({ isOpen: false });
			const wrapper = mount();
			window.panel.notification.set({
				isOpen: true,
				message: "Error",
				theme: "negative"
			});
			await wrapper.vm.$nextTick();
			expect(wrapper.attributes("data-theme")).toBe("negative");
			expect(wrapper.find("p").text()).toBe("Error");
		});

		it("closes the notification", async () => {
			const close = vi.spyOn(window.panel.notification, "close");
			const wrapper = mount();
			await wrapper.findComponent(Button).trigger("click");
			expect(close).toHaveBeenCalledOnce();
		});
	});
});
