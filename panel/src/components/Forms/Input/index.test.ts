import { describe, expect, it } from "@test/unit";
import { mount } from "@vue/test-utils";
import type { Component } from "vue";
import * as inputs from "./index";

const nameable = "button, input, nav, select, textarea, [role]";

describe("inputs", () => {
	describe("ariaLabel prop", () => {
		it.each(Object.entries(inputs))("names the %s", (_name, input) => {
			const wrapper = mount(input as Component, {
				props: {
					id: "name",
					ariaLabel: "Name",
					options: [{ text: "A", value: "a" }]
				}
			});

			const root = wrapper.element.parentElement as HTMLElement;
			const legends = [
				...root.querySelectorAll<HTMLElement>("fieldset > legend")
			].filter((legend) => legend.textContent === "Name");
			const elements = [
				...root.querySelectorAll<HTMLElement>("[aria-label='Name']")
			];

			expect([...legends, ...elements]).toHaveLength(1);
			expect(elements.every((element) => element.matches(nameable))).toBe(true);
		});
	});
});
