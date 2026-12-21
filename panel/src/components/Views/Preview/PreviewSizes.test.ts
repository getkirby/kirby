import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import ButtonGroup from "@/components/Navigation/ButtonGroup.vue";
import PreviewSizes from "./PreviewSizes.vue";

const sizes = {
	small: { icon: "mobile", width: "390px" },
	large: { icon: "display", width: "1440px" }
};

function mount(props = {}, attrs = {}) {
	return vueMount(PreviewSizes, {
		props: {
			sizes,
			...props
		},
		attrs
	});
}

describe("k-preview-sizes", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, ButtonGroup, "k-preview-sizes");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("current prop", () => {
		it("highlights the current size", () => {
			const wrapper = mount({ current: "large" });
			const buttons = wrapper.findAllComponents(Button);

			expect(buttons.map((button) => button.props())).toMatchObject([
				{ current: false, theme: null },
				{ current: true, theme: "info-icon" }
			]);
		});
	});

	describe("sizes prop", () => {
		it("renders a button with the icon of each size", () => {
			const wrapper = mount();
			const buttons = wrapper.findAllComponents(Button);

			expect(buttons.map((button) => button.props())).toMatchObject([
				{ icon: "mobile" },
				{ icon: "display" }
			]);
		});

		it("labels each button with the label and width of its size", () => {
			const wrapper = mount({
				sizes: { small: { icon: "mobile", label: "Mobile", width: "390px" } }
			});
			const button = wrapper.findComponent(Button);

			expect(button.attributes("aria-label")).toBe("Mobile (390px)");
			expect(button.attributes("title")).toBe("Mobile (390px)");
		});

		it("labels each button with the width of its size", () => {
			const wrapper = mount();
			const buttons = wrapper.findAllComponents(Button);

			expect(
				buttons.map((button) => button.attributes("aria-label"))
			).toStrictEqual(["390px", "1440px"]);
			expect(buttons.map((button) => button.attributes("title"))).toStrictEqual(
				["390px", "1440px"]
			);
		});
	});

	// events
	describe("change event", () => {
		it("emits the size of the clicked button", async () => {
			const wrapper = mount();
			await wrapper.findAllComponents(Button)[0].trigger("click");

			expect(wrapper.emitted("change")).toStrictEqual([["small"]]);
		});
	});
});
