import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import Header from "./Header.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(Header, { props, attrs });
}

describe("k-drawer-header", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "HEADER", "k-drawer-header");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders a labelled submit button", () => {
			const wrapper = mount();
			const submit = wrapper.findComponent(Button);
			expect(submit.classes()).toContain("k-drawer-option");
			expect(submit.props()).toMatchObject({
				icon: "check",
				title: "confirm",
				type: "submit"
			});
		});
	});
});
