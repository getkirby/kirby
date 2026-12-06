import { describe, it, expect, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Overlay from "@/components/Layout/Overlay.vue";
import Button from "@/components/Navigation/Button.vue";
import Fatal from "./Fatal.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(Fatal, {
		props,
		attrs,
		attachTo: document.body
	});
}

describe("k-fatal", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Overlay, "k-fatal");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("sets visible on the overlay", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Overlay).props()).toMatchObject({
				visible: true
			});
		});

		it("renders the error message", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-notification p").text()).toBe(
				"The JSON response could not be parsed"
			);
		});

		it("uses the negative theme", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-notification").attributes("data-theme")).toBe(
				"negative"
			);
		});

		it("renders a close button with cancel icon", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "cancel"
			});
		});

		it("calls $panel.notification.close() when the button is clicked", async () => {
			const close = vi.spyOn(window.panel.notification, "close");
			const wrapper = mount();
			await wrapper.findComponent(Button).trigger("click");
			expect(close).toHaveBeenCalledTimes(1);
		});
	});

	// props
	describe("html prop", () => {
		it("writes the html into the iframe document on mount", () => {
			const wrapper = mount({ html: "<h1>Boom</h1>" });
			const iframe = wrapper.find(".k-fatal-iframe")
				.element as HTMLIFrameElement;
			expect(iframe.contentDocument?.body.innerHTML).toContain("<h1>Boom</h1>");
		});

		it("writes an empty document without html", () => {
			const wrapper = mount();
			const iframe = wrapper.find(".k-fatal-iframe")
				.element as HTMLIFrameElement;
			expect(iframe.contentDocument?.body.innerHTML).toBe("");
		});
	});
});
