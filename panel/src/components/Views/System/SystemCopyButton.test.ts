import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import SystemCopyButton from "./SystemCopyButton.vue";

const value = {
	info: { kirby: "7.0.0" },
	security: ["Debug"],
	plugins: [{ name: "a/b", version: "1.0.0" }, { name: "c/d" }]
};

function mount(props = {}, attrs = {}) {
	return vueMount(SystemCopyButton, {
		props: { value, ...props },
		attrs
	});
}

describe("k-system-copy-button", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Button);
	});

	// methods
	describe("copy()", () => {
		it("copies the value as JSON", async () => {
			const wrapper = mount();
			const write = vi
				.spyOn(wrapper.vm.$helper.clipboard, "write")
				.mockImplementation(() => true);
			const success = vi
				.spyOn(window.panel.notification, "success")
				.mockImplementation(() => ({}) as never);

			await wrapper.trigger("click");

			expect(write).toHaveBeenCalledWith(JSON.stringify(value, null, 2));
			expect(success).toHaveBeenCalledWith({ message: "system.info.copied" });
		});
	});
});
