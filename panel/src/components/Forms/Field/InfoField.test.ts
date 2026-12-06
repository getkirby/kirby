import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Box from "@/components/Layout/Box.vue";
import Headline from "@/components/Text/Headline.vue";
import Text from "@/components/Text/Text.vue";
import Field from "../Field.vue";
import InfoField from "./InfoField.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(InfoField, { props, attrs });
}

describe("k-info-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-info-field");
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

	describe("icon prop", () => {
		it("passes the icon to the k-box", () => {
			const wrapper = mount({ icon: "alert" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				icon: "alert"
			});
		});
	});

	describe("label prop", () => {
		it("renders the label as headline", () => {
			const wrapper = mount({ label: "Note" });
			expect(wrapper.findComponent(Headline).text()).toBe("Note");
		});

		it("renders no headline without label", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Headline).exists()).toBe(false);
		});
	});

	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "quickGuide" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				name: "quickGuide"
			});
		});
	});

	describe("text prop", () => {
		it("passes the text to the k-text in the k-box", () => {
			const wrapper = mount({ text: "Some info" });
			expect(
				wrapper.findComponent(Box).findComponent(Text).props()
			).toMatchObject({ text: "Some info" });
		});
	});

	describe("theme prop", () => {
		it("defaults to info", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				theme: "info"
			});
		});

		it("passes the theme to the k-box", () => {
			const wrapper = mount({ theme: "negative" });
			expect(wrapper.findComponent(Box).props()).toMatchObject({
				theme: "negative"
			});
		});
	});

	describe("type prop", () => {
		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "info" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				type: "info"
			});
		});
	});
});
