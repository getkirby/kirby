import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Button from "@/components/Navigation/Button.vue";
import BlockDrawer from "./BlockDrawer.vue";
import FormDrawer from "./FormDrawer.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(BlockDrawer, {
		props,
		attrs,
		global: { stubs: { "k-form-drawer": FormDrawer, teleport: true } }
	});
}

describe("k-block-drawer", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, FormDrawer);
	});

	// slots
	describe("options slot", () => {
		it("labels the option buttons", () => {
			const wrapper = mount({ hidden: true, visible: true });
			const buttons = wrapper
				.findAllComponents(Button)
				.filter((button) => button.classes("k-drawer-option"));

			expect(buttons.map((button) => button.props())).toMatchObject([
				{ icon: "hidden", title: "show" },
				{ icon: "angle-left", title: "prev" },
				{ icon: "angle-right", title: "next" },
				{ icon: "trash", title: "delete" },
				{ icon: "check", title: "confirm" }
			]);
		});
	});
});
