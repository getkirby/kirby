import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import SystemIssues from "./SystemIssues.vue";

const Items = {
	name: "k-items",
	props: ["items"],
	template: `<div class="k-items" />`
};

function mount(props = {}, attrs = {}) {
	return vueMount(SystemIssues, {
		props: { issues: [], ...props },
		attrs,
		global: {
			stubs: { "k-items": Items }
		}
	});
}

describe("SystemIssues.vue", () => {
	// $el
	describe("element", () => {
		const component = (attrs = {}) => mount({}, attrs);

		it.rendersAs(component, "DIV", "k-items");
	});

	// props
	describe("issues prop", () => {
		it("passes the issues as items with negative defaults", () => {
			const wrapper = mount({
				issues: [{ id: "php", text: "PHP" }]
			});

			expect(wrapper.findComponent(Items).props("items")).toEqual([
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
			]);
		});

		it("keeps the icon and theme of an issue", () => {
			const wrapper = mount({
				issues: [{ id: "ready", icon: "check", text: "OK", theme: "positive" }]
			});

			const [item] = wrapper.findComponent(Items).props("items");

			expect(item.image.icon).toBe("check");
			expect(item.theme).toBe("positive");
		});
	});
});
