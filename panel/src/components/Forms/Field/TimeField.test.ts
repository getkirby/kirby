import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import TimeInput from "../Input/TimeInput.vue";
import Times from "../Input/TimeoptionsInput.vue";
import TimeField from "./TimeField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(TimeField, {
		props,
		attrs,
		global: {
			stubs: { "k-dropdown": true }
		}
	});
}

describe("k-time-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-time-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a time k-input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				type: "time"
			});
		});
	});

	// props
	describe("disabled prop", () => {
		it("disables the button for the time options", () => {
			const wrapper = mount({ disabled: true });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				disabled: true
			});
		});
	});

	describe("display prop", () => {
		it("passes the display format to the input and time options", () => {
			const wrapper = mount({ display: "HH:mm" });
			expect(wrapper.findComponent(TimeInput).props()).toMatchObject({
				display: "HH:mm"
			});
			expect(wrapper.findComponent(Times).props("display")).toBe("HH:mm");
		});
	});

	describe("icon prop", () => {
		it("defaults to clock", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "clock"
			});
		});

		it("sets the icon of the button", () => {
			const wrapper = mount({ icon: "alarm" });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				icon: "alarm"
			});
		});
	});

	describe("id prop", () => {
		it("links the k-field label to the k-input", () => {
			const wrapper = mount({ id: "time" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: "time"
			});
			expect(wrapper.findComponent(TimeInput).props()).toMatchObject({
				id: "time"
			});
		});
	});

	describe("times prop", () => {
		it("offers time options by default", () => {
			const wrapper = mount({ value: "10:00:00" });
			expect(wrapper.findComponent(Times).props("value")).toBe("10:00:00");
		});

		it("offers no time options when turned off", () => {
			const wrapper = mount({ times: false });
			expect(wrapper.findComponent(Times).exists()).toBe(false);
			expect(wrapper.findComponent(Button).exists()).toBe(false);
		});
	});

	describe("value prop", () => {
		it("passes the value to the k-input", () => {
			const wrapper = mount({ value: "10:00:00" });
			expect(wrapper.findComponent(Input).props()).toMatchObject({
				value: "10:00:00"
			});
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the k-input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(wrapper.findComponent(Input).vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("select()", () => {
		it("emits the time and closes the time options", () => {
			const wrapper = mount();
			const close = vi.spyOn(wrapper.findComponent(Dropdown).vm, "close");
			wrapper.vm.select("09:30:00");
			expect(wrapper.emitted("input")).toStrictEqual([["09:30:00"]]);
			expect(close).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("click event", () => {
		it("toggles the time options", async () => {
			const wrapper = mount();
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await wrapper.findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	describe("input event", () => {
		it("emits the value of the k-input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("input", "10:00:00");
			expect(wrapper.emitted("input")).toStrictEqual([["10:00:00"]]);
		});

		it("emits an empty string for a cleared k-input", () => {
			const wrapper = mount({ value: "10:00:00" });
			wrapper.findComponent(Input).vm.$emit("input", null);
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
		});

		it("emits the time picked in the time options", () => {
			const wrapper = mount();
			wrapper.findComponent(Times).vm.$emit("input", "09:30:00");
			expect(wrapper.emitted("input")).toStrictEqual([["09:30:00"]]);
		});
	});

	describe("submit event", () => {
		it("emits the submit of the k-input", () => {
			const wrapper = mount();
			wrapper.findComponent(Input).vm.$emit("submit");
			expect(wrapper.emitted("submit")).toHaveLength(1);
		});
	});
});
