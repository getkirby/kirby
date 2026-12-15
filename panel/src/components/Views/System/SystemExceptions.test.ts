import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import SystemExceptions from "./SystemExceptions.vue";

function mount(props = {}) {
	return vueMount(SystemExceptions, { props });
}

describe("k-system-exceptions", () => {
	// $el
	describe("element", () => {
		it("renders nothing", () => {
			const wrapper = mount();
			expect(wrapper.html()).toBe("");
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		it("prints the exceptions", () => {
			const info = vi.spyOn(console, "info").mockImplementation(() => {});
			const warn = vi.spyOn(console, "warn").mockImplementation(() => {});

			mount({ exceptions: ["A", "B"] });

			expect(info).toHaveBeenCalledTimes(2);
			expect(warn.mock.calls).toEqual([["A"], ["B"]]);
		});

		it("stays silent without exceptions", () => {
			const info = vi.spyOn(console, "info").mockImplementation(() => {});

			mount();

			expect(info).not.toHaveBeenCalled();
		});
	});
});
