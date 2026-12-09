import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import HeadlineField from "./HeadlineField.vue";

const Field = {
	name: "k-field",
	template: `<div><slot name="header" /><slot /></div>`
};

function mount(props = {}, attrs = {}) {
	return vueMount(HeadlineField, { props, attrs });
}

// a literal <k-field> tag only renders the default slot
function field(props = {}) {
	return vueMount(HeadlineField, {
		props,
		global: {
			stubs: { "k-field": Field }
		}
	});
}

describe("k-headline-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "K-FIELD", "k-headline-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("help prop", () => {
		it("passes the help text to the k-field", () => {
			const wrapper = mount({ help: "Some help" });
			expect(wrapper.attributes("help")).toBe("Some help");
		});
	});

	describe("label prop", () => {
		it("renders the label as headline", () => {
			const wrapper = field({ label: "Details" });
			const headline = wrapper.find("k-headline");
			expect(headline.text()).toBe("Details");
			expect(headline.classes()).toContain("h2");
		});
	});

	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "details" });
			expect(wrapper.attributes("name")).toBe("details");
		});
	});

	describe("type prop", () => {
		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "headline" });
			expect(wrapper.attributes("type")).toBe("headline");
		});
	});
});
