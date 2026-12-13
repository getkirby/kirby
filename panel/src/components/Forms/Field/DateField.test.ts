import { afterAll, beforeAll, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import Field from "../Field.vue";
import Input from "../Input.vue";
import Calendar from "../Input/CalendarInput.vue";
import DateInput from "../Input/DateInput.vue";
import TimeInput from "../Input/TimeInput.vue";
import Times from "../Input/TimeoptionsInput.vue";
import DateField from "./DateField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(DateField, {
		props,
		attrs,
		global: {
			stubs: { "k-dropdown": true }
		}
	});
}

function inputs(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAllComponents(Input);
}

describe("k-date-field", () => {
	beforeAll(() => {
		vi.useFakeTimers();
		vi.setSystemTime(new Date(2022, 0, 15, 14, 30));
	});

	afterAll(() => {
		vi.useRealTimers();
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-date-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("calendar prop", () => {
		it("offers a calendar by default", () => {
			const wrapper = mount({ max: "2022-12-31", min: "2022-01-01" });
			expect(wrapper.findComponent(Calendar).props()).toMatchObject({
				max: "2022-12-31",
				min: "2022-01-01"
			});
			expect(inputs(wrapper)[0].findComponent(Button).props()).toMatchObject({
				title: "date.select"
			});
		});

		it("leaves the arrow keys to the calendar", () => {
			const wrapper = mount();
			expect(inputs(wrapper)[0].findComponent(Dropdown).props()).toMatchObject({
				navigate: false
			});
		});

		it("offers no calendar when turned off", () => {
			const wrapper = mount({ calendar: false });
			expect(wrapper.findComponent(Calendar).exists()).toBe(false);
		});

		it("offers no calendar when disabled", () => {
			const wrapper = mount({ disabled: true });
			expect(wrapper.findComponent(Calendar).exists()).toBe(false);
		});
	});

	describe("icon prop", () => {
		it("defaults to calendar", () => {
			const wrapper = mount();
			expect(inputs(wrapper)[0].findComponent(Button).props()).toMatchObject({
				icon: "calendar"
			});
		});
	});

	describe("max prop", () => {
		it("passes its time to the time input on its day", () => {
			const wrapper = mount({
				max: "2024-09-19 18:00:00",
				value: "2024-09-19 15:00:00"
			});
			expect(inputs(wrapper)[0].findComponent(DateInput).props()).toMatchObject(
				{ max: "2024-09-19 18:00:00" }
			);
			expect(inputs(wrapper)[1].findComponent(TimeInput).props()).toMatchObject(
				{ max: "18:00:00" }
			);
		});

		it("passes no time to the time input on another day", () => {
			const wrapper = mount({
				max: "2024-09-30 18:00:00",
				value: "2024-09-20 15:00:00"
			});
			expect(inputs(wrapper)[1].findComponent(TimeInput).props()).toMatchObject(
				{ max: undefined }
			);
		});

		it("passes no time to the time input for a date without a time", () => {
			const wrapper = mount({
				max: "2024-09-19",
				value: "2024-09-19 15:00:00"
			});
			expect(inputs(wrapper)[0].findComponent(DateInput).props()).toMatchObject(
				{ max: "2024-09-19" }
			);
			expect(inputs(wrapper)[1].findComponent(TimeInput).props()).toMatchObject(
				{ max: undefined }
			);
		});
	});

	describe("min prop", () => {
		it("passes its time to the time input on its day", () => {
			const wrapper = mount({
				min: "2024-09-19 14:16:10",
				value: "2024-09-19 15:00:00"
			});
			expect(inputs(wrapper)[0].findComponent(DateInput).props()).toMatchObject(
				{ min: "2024-09-19 14:16:10" }
			);
			expect(inputs(wrapper)[1].findComponent(TimeInput).props()).toMatchObject(
				{ min: "14:16:10" }
			);
		});

		it("passes no time to the time input on another day", () => {
			const wrapper = mount({
				min: "2024-09-19 14:16:10",
				value: "2024-09-20 15:00:00"
			});
			expect(inputs(wrapper)[1].findComponent(TimeInput).props()).toMatchObject(
				{ min: undefined }
			);
		});

		it("passes its time once the date moves onto its day", async () => {
			const wrapper = mount({
				min: "2024-09-19 14:16:10",
				value: "2024-09-20 15:00:00"
			});
			inputs(wrapper)[0].vm.$emit("input", "2024-09-19");
			await wrapper.vm.$nextTick();
			expect(inputs(wrapper)[1].findComponent(TimeInput).props()).toMatchObject(
				{ min: "14:16:10" }
			);
		});
	});

	describe("time prop", () => {
		it("adds a time input by default", () => {
			const wrapper = mount();
			expect(
				wrapper.find(".k-date-field-body").attributes("data-has-time")
			).toBe("true");
			expect(inputs(wrapper).map((input) => input.props())).toMatchObject([
				{ type: "date" },
				{ type: "time" }
			]);
		});

		it("passes the time options to the time input", () => {
			const step = { size: 30, unit: "minute" };
			const wrapper = mount({
				time: { display: "HH:mm", icon: "alarm", step }
			});
			const time = inputs(wrapper)[1];
			expect(time.props()).toMatchObject({ icon: "alarm" });
			expect(time.findComponent(TimeInput).props()).toMatchObject({
				display: "HH:mm",
				step
			});
		});

		it("adds no time input when turned off", () => {
			const wrapper = mount({ time: false });
			expect(inputs(wrapper)).toHaveLength(1);
			expect(
				wrapper.find(".k-date-field-body").attributes("data-has-time")
			).toBe("false");
		});

		it("offers time options by default", () => {
			const wrapper = mount({ time: { display: "HH:mm" } });
			expect(wrapper.findComponent(Times).props("display")).toBe("HH:mm");
		});

		it("passes the time to the time options", () => {
			const wrapper = mount({ value: "2022-03-04 15:00:00" });
			expect(wrapper.findComponent(Times).props("value")).toBe("15:00:00");
		});

		it("offers no time options when turned off", () => {
			const wrapper = mount({ time: { times: false } });
			expect(wrapper.findComponent(Times).exists()).toBe(false);
		});
	});

	describe("value prop", () => {
		it("passes the date and time parts to the inputs", () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			expect(inputs(wrapper)[0].props()).toMatchObject({ value: "2022-03-04" });
			expect(inputs(wrapper)[1].props()).toMatchObject({ value: "05:06:07" });
		});
	});

	// computed
	describe("isEmpty computed", () => {
		it("is empty without date and time", () => {
			const wrapper = mount();
			expect(wrapper.vm.isEmpty).toBe(true);
		});

		it("is empty without time when it uses time", () => {
			const wrapper = mount({ value: "2022-03-04" });
			wrapper.vm.iso.time = null;
			expect(wrapper.vm.isEmpty).toBe(true);
		});

		it("needs only a date without time", () => {
			const wrapper = mount({ time: false, value: "2022-03-04" });
			expect(wrapper.vm.isEmpty).toBe(false);
		});
	});

	// watch
	describe("value watcher", () => {
		it("passes the new parts to the inputs", async () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			await wrapper.setProps({ value: "2023-04-05 06:07:08" } as never);
			expect(inputs(wrapper)[0].props()).toMatchObject({ value: "2023-04-05" });
			expect(inputs(wrapper)[1].props()).toMatchObject({ value: "06:07:08" });
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the date input", () => {
			const wrapper = mount();
			const focus = vi.spyOn(inputs(wrapper)[0].vm, "focus");
			wrapper.vm.focus();
			expect(focus).toHaveBeenCalledOnce();
		});
	});

	describe("now()", () => {
		it("returns the current date and time", () => {
			const wrapper = mount();
			expect(wrapper.vm.now()).toStrictEqual({
				date: "2022-01-15",
				time: "14:30:00"
			});
		});

		it("uses midnight without time", () => {
			const wrapper = mount({ time: false });
			expect(wrapper.vm.now()).toMatchObject({ time: "00:00:00" });
		});
	});

	describe("onDateInput()", () => {
		it("emits the date with the current time for an empty time", () => {
			const wrapper = mount();
			wrapper.vm.onDateInput("2022-03-04");
			expect(wrapper.emitted("input")).toStrictEqual([["2022-03-04 14:30:00"]]);
		});

		it("keeps the time", () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			wrapper.vm.onDateInput("2022-03-05");
			expect(wrapper.emitted("input")).toStrictEqual([["2022-03-05 05:06:07"]]);
		});

		it("emits an empty string when cleared", () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			wrapper.vm.onDateInput("");
			expect(wrapper.emitted("input")).toStrictEqual([[""]]);
		});
	});

	describe("onTimeInput()", () => {
		it("emits the time with today for an empty date", () => {
			const wrapper = mount();
			wrapper.vm.onTimeInput("08:00:00");
			expect(wrapper.emitted("input")).toStrictEqual([["2022-01-15 08:00:00"]]);
		});

		it("keeps the date", () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			wrapper.vm.onTimeInput("08:00:00");
			expect(wrapper.emitted("input")).toStrictEqual([["2022-03-04 08:00:00"]]);
		});
	});

	describe("onTimesInput()", () => {
		it("closes the time options and emits the time", () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			const close = vi.spyOn(
				inputs(wrapper)[1].findComponent(Dropdown).vm,
				"close"
			);
			wrapper.vm.onTimesInput("09:30:00");
			expect(close).toHaveBeenCalledOnce();
			expect(wrapper.emitted("input")).toStrictEqual([["2022-03-04 09:30:00"]]);
		});
	});

	describe("timeBoundary()", () => {
		it("returns the time of a boundary on the same day", () => {
			const wrapper = mount({ value: "2024-09-19 15:00:00" });
			expect(wrapper.vm.timeBoundary("2024-09-19 14:16:10")).toBe("14:16:10");
		});

		it("returns nothing for a boundary on another day", () => {
			const wrapper = mount({ value: "2024-09-20 15:00:00" });
			expect(wrapper.vm.timeBoundary("2024-09-19 14:16:10")).toBeUndefined();
		});

		it("returns nothing for a boundary without a time", () => {
			const wrapper = mount({ value: "2024-09-19 15:00:00" });
			expect(wrapper.vm.timeBoundary("2024-09-19")).toBeUndefined();
		});

		it("returns nothing without a date", () => {
			const wrapper = mount();
			expect(wrapper.vm.timeBoundary("2024-09-19 14:16:10")).toBeUndefined();
		});

		it("returns nothing without a boundary", () => {
			const wrapper = mount({ value: "2024-09-19 15:00:00" });
			expect(wrapper.vm.timeBoundary(undefined)).toBeUndefined();
		});
	});

	describe("toIso()", () => {
		it("splits a value into date and time", () => {
			const wrapper = mount();
			expect(wrapper.vm.toIso("2022-03-04 05:06:07")).toStrictEqual({
				date: "2022-03-04",
				time: "05:06:07"
			});
		});

		it("returns null parts for no date", () => {
			const wrapper = mount();
			expect(wrapper.vm.toIso("")).toStrictEqual({ date: null, time: null });
		});
	});

	// events
	describe("click event", () => {
		it("toggles the calendar", async () => {
			const wrapper = mount();
			const toggle = vi.spyOn(
				inputs(wrapper)[0].findComponent(Dropdown).vm,
				"toggle"
			);
			await inputs(wrapper)[0].findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});

		it("toggles the time options", async () => {
			const wrapper = mount();
			const toggle = vi.spyOn(
				inputs(wrapper)[1].findComponent(Dropdown).vm,
				"toggle"
			);
			await inputs(wrapper)[1].findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	describe("input event", () => {
		it("emits the date picked in the calendar", () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			wrapper.findComponent(Calendar).vm.$emit("input", "2022-03-10");
			expect(wrapper.emitted("input")).toStrictEqual([["2022-03-10 05:06:07"]]);
		});

		it("emits the time picked in the time options", () => {
			const wrapper = mount({ value: "2022-03-04 05:06:07" });
			wrapper.findComponent(Times).vm.$emit("input", "10:00:00");
			expect(wrapper.emitted("input")).toStrictEqual([["2022-03-04 10:00:00"]]);
		});
	});

	describe("submit event", () => {
		it.each([[0], [1]])("emits the submit of input %i", (index) => {
			const wrapper = mount();
			inputs(wrapper)[index].vm.$emit("submit");
			expect(wrapper.emitted("submit")).toHaveLength(1);
		});
	});
});
