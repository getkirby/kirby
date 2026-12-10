import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Header from "./Header.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Header, { props, attrs, slots });
}

describe("k-header", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "HEADER", "k-header");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("editable prop", () => {
		it("defaults to false", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-editable")).toBe("false");
			expect(wrapper.find("button.k-header-title-button").exists()).toBe(false);
		});

		it("renders value as attribute and a button", () => {
			const wrapper = mount({ editable: true });
			expect(wrapper.attributes("data-editable")).toBe("true");
			expect(wrapper.find("button.k-header-title-button").exists()).toBe(true);
		});
	});

	// events
	describe("edit event", () => {
		it("emits edit when the title button is clicked", async () => {
			const wrapper = mount({ editable: true });
			await wrapper.find("button.k-header-title-button").trigger("click");
			expect(wrapper.emitted("edit")).toHaveLength(1);
		});
	});

	// slots
	describe("default slot", () => {
		it("renders slotted content", () => {
			const wrapper = mount({}, {}, { default: "My Title" });
			expect(wrapper.find(".k-header-title").text()).toContain("My Title");
		});

		it("renders the title inside the edit button when editable", () => {
			const wrapper = mount({ editable: true }, {}, { default: "My Title" });
			const button = wrapper.find("button.k-header-title-button");
			expect(button.find(".k-header-title-text").text()).toBe("My Title");
		});
	});

	describe("buttons slot", () => {
		it("renders the buttons in the buttons area", () => {
			const wrapper = mount({}, {}, { buttons: "<button>Save</button>" });
			expect(wrapper.find(".k-header-buttons button").text()).toBe("Save");
		});

		it("does not render buttons area when not provided", () => {
			const wrapper = mount();
			expect(wrapper.find(".k-header-buttons").exists()).toBe(false);
		});
	});
});
