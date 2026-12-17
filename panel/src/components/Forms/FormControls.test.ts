import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Dropdown from "@/components/Dropdowns/Dropdown.vue";
import DropdownItem from "@/components/Dropdowns/DropdownItem.vue";
import Button from "@/components/Navigation/Button.vue";
import ButtonGroup from "@/components/Navigation/ButtonGroup.vue";
import type { DialogState } from "@/panel/dialog";
import FormControls from "./FormControls.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(FormControls, {
		props,
		attrs,
		global: {
			stubs: { "k-dropdown": true }
		}
	});
}

function buttons(wrapper: ReturnType<typeof mount>) {
	return wrapper.findAllComponents(Button);
}

function icons(wrapper: ReturnType<typeof mount>) {
	return buttons(wrapper).map(
		(button) => (button.props() as { icon?: string }).icon
	);
}

describe("k-form-controls", () => {
	// $el
	describe("element", () => {
		const component = (attrs = {}) => mount({ hasDiff: true }, attrs);

		it.rendersAs(component, ButtonGroup, "k-form-controls");
		it.acceptsClass(component);
		it.acceptsStyle(component);

		it("renders nothing without changes", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-form-controls").exists()).toBe(false);
		});
	});

	// props
	describe("editor prop", () => {
		it("shows who edits the content", () => {
			const wrapper = mount({ editor: "editor@getkirby.com", hasDiff: true });
			expect(wrapper.find("dd").text()).toBe("editor@getkirby.com");
		});
	});

	describe("hasDiff prop", () => {
		it("offers to discard or save the changes", () => {
			const wrapper = mount({ hasDiff: true });
			expect(icons(wrapper)).toStrictEqual(["undo", "check", "dots"]);
			expect(buttons(wrapper)[1].props()).toMatchObject({ text: "save" });
			expect(wrapper.find("p").text()).toBe("form.unsaved");
		});
	});

	describe("isLocked prop", () => {
		it("shows the lock of the other editor", () => {
			const wrapper = mount({
				editor: "editor@getkirby.com",
				hasDiff: true,
				isLocked: true
			});
			expect(icons(wrapper)).toStrictEqual(["lock"]);
			expect(buttons(wrapper)[0].props()).toMatchObject({
				text: "editor@getkirby.com",
				theme: "negative"
			});
			expect(wrapper.find("p").text()).toBe("form.locked");
		});
	});

	describe("isProcessing prop", () => {
		it("disables the buttons and shows a loader", () => {
			const wrapper = mount({ hasDiff: true, isProcessing: true });
			expect(
				buttons(wrapper).every(
					(button) => (button.props() as { disabled?: boolean }).disabled
				)
			).toBe(true);
			expect(icons(wrapper)[1]).toBe("loader");
		});
	});

	describe("modified prop", () => {
		it("shows when the content was changed", () => {
			const wrapper = mount({
				hasDiff: true,
				modified: "2022-01-15 14:30:00"
			});
			expect(wrapper.find("dd").text()).toBe("2022-01-15 14:30:00");
		});
	});

	describe("preview prop", () => {
		it("links to the preview of the changes", () => {
			const wrapper = mount({ hasDiff: true, preview: "/preview" });
			const link = wrapper.findComponent(DropdownItem);
			expect(link.props()).toMatchObject({ link: "/preview" });
			expect(link.text()).toBe("form.preview");
		});

		it("offers no preview by default", () => {
			const wrapper = mount({ hasDiff: true });
			expect(wrapper.findComponent(DropdownItem).exists()).toBe(false);
		});
	});

	describe("size prop", () => {
		it("defaults to sm", () => {
			const wrapper = mount({ hasDiff: true });
			expect(buttons(wrapper)[0].props()).toMatchObject({ size: "sm" });
		});
	});

	// methods
	describe("discard()", () => {
		it("asks to discard the changes", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ hasDiff: true });
			wrapper.vm.discard();
			const dialog = open.mock.calls[0][0] as DialogState;
			expect(dialog.component).toBe("k-remove-dialog");
			expect(String(dialog.props.text)).toBe("form.discard.confirm");
			dialog.on.submit();
			expect(wrapper.emitted("discard")).toHaveLength(1);
		});

		it("names the other editor of the changes", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ editor: "editor@getkirby.com", hasDiff: true });
			wrapper.vm.discard();
			const dialog = open.mock.calls[0][0] as DialogState;
			expect(String(dialog.props.text)).toBe("form.discard.confirm.editor");
		});
	});

	// events
	describe("click event", () => {
		it("asks to discard with the discard button", async () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ hasDiff: true });
			await buttons(wrapper)[0].trigger("click");
			expect(open).toHaveBeenCalledOnce();
		});

		it("toggles the details with the options button", async () => {
			const wrapper = mount({ hasDiff: true });
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await buttons(wrapper)[2].trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});

		it("toggles the details with the lock button", async () => {
			const wrapper = mount({ isLocked: true });
			const toggle = vi.spyOn(wrapper.findComponent(Dropdown).vm, "toggle");
			await buttons(wrapper)[0].trigger("click");
			expect(toggle).toHaveBeenCalledOnce();
		});
	});

	describe("submit event", () => {
		it("is emitted by the save button", async () => {
			const wrapper = mount({ hasDiff: true });
			await buttons(wrapper)[1].trigger("click");
			expect(wrapper.emitted("submit")).toHaveLength(1);
		});
	});
});
