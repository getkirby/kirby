import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import Button from "@/components/Navigation/Button.vue";
import Toolbar from "./Toolbar.vue";

const bold = { click: vi.fn(), icon: "bold", label: "Bold" };

function mount(props = {}, attrs = {}) {
	return vueMount(Toolbar, {
		props: { buttons: [bold], ...props },
		attrs,
		global: { stubs: { "k-dropdown": true } }
	});
}

describe("k-toolbar", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "NAV", "k-toolbar");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("buttons prop", () => {
		it("renders a k-button for each button", () => {
			const wrapper = mount({
				buttons: [
					bold,
					{
						class: "is-wide",
						current: true,
						disabled: true,
						icon: "code",
						title: "Code"
					}
				]
			});
			const buttons = wrapper.findAllComponents(Button);
			expect(buttons[0].props()).toMatchObject({
				icon: "bold",
				title: "Bold"
			});
			expect(buttons[0].attributes("tabindex")).toBe("0");
			expect(buttons[1].props()).toMatchObject({
				current: true,
				disabled: true,
				title: "Code"
			});
			expect(buttons[1].classes()).toContain("k-toolbar-button");
			expect(buttons[1].classes()).toContain("is-wide");
		});

		it("renders a separator", () => {
			const wrapper = mount({ buttons: [bold, "|", bold] });
			const buttons = wrapper.findAllComponents(Button);
			const children = wrapper.findAll(":scope > *");
			expect(children).toHaveLength(3);
			expect(children[0].element).toBe(buttons[0].element);
			expect(children[1].element.tagName).toBe("HR");
			expect(children[2].element).toBe(buttons[1].element);
		});

		it("hides a button when it should not show", () => {
			const wrapper = mount({ buttons: [bold, { ...bold, when: false }] });
			expect(wrapper.findAllComponents(Button)).toHaveLength(1);
		});

		it("renders a k-dropdown for a button with dropdown", () => {
			const dropdown = [{ label: "H1" }];
			const wrapper = mount({ buttons: [{ ...bold, dropdown }] });
			expect(wrapper.findComponent(Dropdown).props("options")).toStrictEqual(
				dropdown
			);
		});

		it("renders nothing without buttons", () => {
			const wrapper = mount({ buttons: [] });
			expect(wrapper.find("nav").exists()).toBe(false);
		});
	});

	describe("theme prop", () => {
		it("defaults to light with dark dropdowns", () => {
			const wrapper = mount({ buttons: [{ ...bold, dropdown: [{}] }] });
			expect(wrapper.attributes("data-theme")).toBe("light");
			expect(wrapper.findComponent(Dropdown).props("theme")).toBe("dark");
		});

		it("uses light dropdowns in a dark toolbar", () => {
			const wrapper = mount({
				buttons: [{ ...bold, dropdown: [{}] }],
				theme: "dark"
			});
			expect(wrapper.findComponent(Dropdown).props("theme")).toBe("light");
		});
	});

	// methods
	describe("close()", () => {
		it("closes all dropdowns", () => {
			const wrapper = mount({
				buttons: [
					{ ...bold, dropdown: [{}] },
					{ ...bold, dropdown: [{}] }
				]
			});
			const [first, second] = wrapper
				.findAllComponents(Dropdown)
				.map((dropdown) => vi.spyOn(dropdown.vm, "close"));
			wrapper.vm.close();
			expect(first).toHaveBeenCalledOnce();
			expect(second).toHaveBeenCalledOnce();
		});
	});

	// events
	describe("click event", () => {
		it("calls the click handler of the button", async () => {
			const wrapper = mount();
			await wrapper.findComponent(Button).trigger("click");
			expect(bold.click).toHaveBeenCalledOnce();
		});

		it("toggles the dropdown of the button", async () => {
			const wrapper = mount({ buttons: [{ ...bold, dropdown: [{}] }] });
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await wrapper.findComponent(Button).trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
			expect(bold.click).not.toHaveBeenCalled();
		});
	});

	describe("keydown event", () => {
		it("calls the key handler of the button", async () => {
			const key = vi.fn();
			const wrapper = mount({ buttons: [{ ...bold, key }] });
			await wrapper
				.findComponent(Button)
				.trigger("keydown", { key: "ArrowDown" });
			expect(key).toHaveBeenCalledOnce();
		});
	});
});
