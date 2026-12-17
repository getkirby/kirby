import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Headline from "@/components/Text/Headline.vue";
import Field from "../Field.vue";
import HeadlineField from "./HeadlineField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(HeadlineField, { props, attrs });
}

describe("k-headline-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-headline-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("help prop", () => {
		it("passes the help text to the k-field", () => {
			const wrapper = mount({ help: "Some help" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				help: "Some help"
			});
		});
	});

	describe("label prop", () => {
		it("renders the label as headline", () => {
			const wrapper = mount({ label: "Details" });
			const headline = wrapper.findComponent(Headline);
			expect(headline.text()).toBe("Details");
			expect(headline.classes()).toContain("h2");
		});
	});

	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "details" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				name: "details"
			});
		});
	});

	describe("type prop", () => {
		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "headline" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				type: "headline"
			});
		});
	});
});
