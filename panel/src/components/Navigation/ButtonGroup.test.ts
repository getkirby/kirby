import { describe, it, expect } from "@test/unit";
import { mount as vueMount, type VueWrapper } from "@vue/test-utils";
import Button from "./Button.vue";
import ButtonGroup from "./ButtonGroup.vue";

const buttons = [{ text: "Edit" }, { text: "Delete" }];

/**
 * Returns the props of each rendered k-button
 */
function props(wrapper: VueWrapper) {
	return wrapper.findAllComponents(Button).map((button) => button.props());
}

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(ButtonGroup, { props, attrs, slots });
}

describe("k-button-group", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-button-group");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("buttons prop", () => {
		it("renders a k-button for each item", () => {
			const wrapper = mount({ buttons });
			expect(wrapper.findAllComponents(Button)).toHaveLength(2);
		});

		it("passes button object data to each k-button", () => {
			const wrapper = mount({ buttons: [{ text: "Edit", icon: "edit" }] });
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				text: "Edit",
				icon: "edit"
			});
		});
	});

	describe("layout prop", () => {
		it("renders as data-layout attribute", () => {
			const wrapper = mount({ layout: "collapsed" });
			expect(wrapper.attributes("data-layout")).toBe("collapsed");
		});
	});

	describe("responsive prop", () => {
		it("passes to each k-button", () => {
			const wrapper = mount({ buttons, responsive: true });
			expect(props(wrapper)).toMatchObject([
				{ responsive: true },
				{ responsive: true }
			]);
		});

		it("is overridden by individual button config", () => {
			const wrapper = mount({
				responsive: true,
				buttons: [{ text: "Edit", responsive: false }]
			});
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				responsive: false
			});
		});
	});

	describe("size prop", () => {
		it("passes to each k-button", () => {
			const wrapper = mount({ buttons, size: "sm" });
			expect(props(wrapper)).toMatchObject([{ size: "sm" }, { size: "sm" }]);
		});

		it("is overridden by individual button config", () => {
			const wrapper = mount({
				size: "sm",
				buttons: [{ text: "Edit", size: "xs" }]
			});
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				size: "xs"
			});
		});
	});

	describe("theme prop", () => {
		it("passes to each k-button", () => {
			const wrapper = mount({ buttons, theme: "positive" });
			expect(props(wrapper)).toMatchObject([
				{ theme: "positive" },
				{ theme: "positive" }
			]);
		});

		it("is overridden by individual button config", () => {
			const wrapper = mount({
				theme: "positive",
				buttons: [{ text: "Edit", theme: "negative" }]
			});
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				theme: "negative"
			});
		});
	});

	describe("variant prop", () => {
		it("passes to each k-button", () => {
			const wrapper = mount({ buttons, variant: "filled" });
			expect(props(wrapper)).toMatchObject([
				{ variant: "filled" },
				{ variant: "filled" }
			]);
		});

		it("is overridden by individual button config", () => {
			const wrapper = mount({
				variant: "filled",
				buttons: [{ text: "Edit", variant: "dimmed" }]
			});
			expect(wrapper.findComponent(Button).props()).toMatchObject({
				variant: "dimmed"
			});
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content instead of buttons", () => {
			const slot = "<button>Custom</button>";
			const wrapper = mount({ buttons }, {}, { default: slot });
			expect(wrapper.element.innerHTML).toBe(slot);
		});
	});
});
