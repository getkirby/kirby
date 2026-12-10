import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import ButtonGroup from "./ButtonGroup.vue";
import PrevNext from "./PrevNext.vue";

/**
 * Returns the buttons handed to the button group
 */
function buttons(props = {}) {
	const wrapper = mount(props);
	return wrapper.findComponent(ButtonGroup).props("buttons")!;
}

function mount(props = {}, attrs = {}) {
	return vueMount(PrevNext, { props, attrs });
}

describe("k-prev-next", () => {
	// $el
	describe("element", () => {
		const component = (attrs = {}) => mount({ prev: { link: "/prev" } }, attrs);

		it.rendersAs(component, ButtonGroup, "k-prev-next");
		it.acceptsClass(component);
		it.acceptsStyle(component);

		it("does not render when both prev and next are disabled", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(ButtonGroup).exists()).toBe(false);
		});

		it("renders when prev is enabled", () => {
			const wrapper = mount({ prev: { link: "/prev" } });
			expect(wrapper.findComponent(ButtonGroup).exists()).toBe(true);
		});

		it("renders when next is enabled", () => {
			const wrapper = mount({ next: { link: "/next" } });
			expect(wrapper.findComponent(ButtonGroup).exists()).toBe(true);
		});
	});

	// props
	describe("next prop", () => {
		it("defaults to a disabled button", () => {
			expect(buttons({ prev: { link: "/prev" } })[1]).toStrictEqual({
				disabled: true,
				icon: "angle-right",
				link: "#"
			});
		});

		it("passes config to the right button with angle-right icon", () => {
			expect(buttons({ next: { link: "/next" } })[1]).toStrictEqual({
				icon: "angle-right",
				link: "/next"
			});
		});
	});

	describe("prev prop", () => {
		it("defaults to a disabled button", () => {
			expect(buttons({ next: { link: "/next" } })[0]).toStrictEqual({
				disabled: true,
				icon: "angle-left",
				link: "#"
			});
		});

		it("passes config to the left button with angle-left icon", () => {
			expect(buttons({ prev: { link: "/prev" } })[0]).toStrictEqual({
				icon: "angle-left",
				link: "/prev"
			});
		});
	});
});
