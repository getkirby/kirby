import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Items from "@/components/Collection/Items.vue";
import SystemIssues from "./SystemIssues.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(SystemIssues, {
		props: { issues: [], ...props },
		attrs,
		global: { stubs: { "k-items": true } }
	});
}

describe("SystemIssues.vue", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Items);
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("issues prop", () => {
		it("keeps the icon and theme of an issue", () => {
			const wrapper = mount({
				issues: [{ id: "ready", icon: "check", text: "OK", theme: "positive" }]
			});

			expect(wrapper.findComponent(Items).props()).toMatchObject({
				items: [{ image: { icon: "check" }, theme: "positive" }]
			});
		});

		it("passes the issues as items with negative defaults", () => {
			const wrapper = mount({
				issues: [{ id: "php", text: "PHP" }]
			});

			expect(wrapper.findComponent(Items).props()).toMatchObject({
				items: [
					{
						id: "php",
						image: {
							back: "light-dark(var(--theme-color-200), var(--theme-color-900))",
							color: "var(--theme-color-icon)",
							icon: "alert"
						},
						target: "_blank",
						text: "PHP",
						theme: "negative"
					}
				]
			});
		});
	});
});
