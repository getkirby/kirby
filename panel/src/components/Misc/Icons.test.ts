import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Icons from "./Icons.vue";

const $panel = {
	plugins: {
		icons: {
			edit: '<path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25z"/>',
			close:
				'<path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/>'
		}
	}
};

function mount(props = {}, attrs = {}) {
	return vueMount(Icons, { props, attrs, global: { mocks: { $panel } } });
}

describe("k-icons", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "svg", "k-icons");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("is always aria-hidden", () => {
			const wrapper = mount();
			expect(wrapper.attributes("aria-hidden")).toBe("true");
		});

		it("renders a <symbol> for each icon", () => {
			const wrapper = mount();
			expect(wrapper.findAll("symbol")).toHaveLength(2);
		});

		it("sets the symbol id from the icon type", () => {
			const wrapper = mount();
			expect(wrapper.find("symbol#icon-edit").exists()).toBe(true);
			expect(wrapper.find("symbol#icon-close").exists()).toBe(true);
		});

		it("sets viewBox on each symbol", () => {
			const wrapper = mount();
			const viewBoxes = wrapper
				.findAll("symbol")
				.map((symbol) => symbol.attributes("viewBox"));

			expect(viewBoxes).toStrictEqual(["0 0 24 24", "0 0 24 24"]);
		});

		it("renders the icon svg content", () => {
			const wrapper = mount();
			const icon = wrapper.find("symbol#icon-edit");
			expect(icon.element.innerHTML).toContain(
				"M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25z"
			);
		});
	});
});
