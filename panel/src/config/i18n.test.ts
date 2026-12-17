import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";

const TestComponent = {
	props: { disabled: { type: Boolean, default: false } },
	template: `<div v-direction></div>`
};

// the setup installs the plugin with `v-direction` like the app does
function mountWithDirective(disabled = false) {
	return mount(TestComponent, { props: { disabled } });
}

describe("config.i18n", () => {
	describe("v-direction directive", () => {
		it("sets el.dir from Panel language when component is not disabled", () => {
			const wrapper = mountWithDirective(false);
			expect(wrapper.element.dir).toBe("ltr");
		});

		it("removes dir attribute when component is disabled", () => {
			const wrapper = mountWithDirective(true);
			expect(wrapper.element.hasAttribute("dir")).toBe(false);
		});

		it("updates el.dir when disabled changes to false", async () => {
			const wrapper = mountWithDirective(true);
			await wrapper.setProps({ disabled: false });
			expect(wrapper.element.dir).toBe("ltr");
		});

		it("removes dir attribute when disabled changes to true", async () => {
			const wrapper = mountWithDirective(false);
			await wrapper.setProps({ disabled: true });
			expect(wrapper.element.hasAttribute("dir")).toBe(false);
		});

		it("reflects Panel language direction", () => {
			window.panel.language.set({ direction: "rtl" });
			const wrapper = mountWithDirective(false);
			expect(wrapper.element.dir).toBe("rtl");

			window.panel.language.set({ direction: "ltr" });
			expect(wrapper.element.dir).toBe("rtl");
		});
	});
});
