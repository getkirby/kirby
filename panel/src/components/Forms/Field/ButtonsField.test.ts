import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Empty from "@/components/Collection/Empty.vue";
import Button from "@/components/Navigation/Button.vue";
import ButtonGroup from "@/components/Navigation/ButtonGroup.vue";
import Field from "../Field.vue";
import ButtonsField from "./ButtonsField.vue";

const buttons = [
	{ dialog: "users/a/changeEmail", icon: "email", text: "Email" },
	{ disabled: true, drawer: "users/a/totp", icon: "qr-code", text: "TOTP" }
];

function mount(props = {}, attrs = {}) {
	return vueMount(ButtonsField, {
		props: { buttons, ...props },
		attrs
	});
}

describe("k-buttons-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-buttons-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders a field without input", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				input: false,
				type: "buttons"
			});
		});
	});

	// props
	describe("buttons prop", () => {
		it("renders a filled k-button for each button", () => {
			const wrapper = mount();
			const items = wrapper
				.findComponent(ButtonGroup)
				.findAllComponents(Button);
			expect(items.map((item) => item.props())).toMatchObject([
				{ dialog: "users/a/changeEmail", text: "Email", variant: "filled" },
				{ drawer: "users/a/totp", text: "TOTP" }
			]);
		});

		it("shows the arrow only for enabled buttons", () => {
			const wrapper = mount();
			const items = wrapper.findAllComponents(Button);
			expect(items.map((item) => item.props())).toMatchObject([
				{ dropdown: true },
				{ dropdown: false }
			]);
		});

		it("renders k-empty without buttons", () => {
			const wrapper = mount({ buttons: [] });
			const empty = wrapper.findComponent(Empty);
			expect(empty.props()).toMatchObject({ icon: "bars" });
			expect(empty.text()).toBe("buttons.empty");
			expect(wrapper.findComponent(ButtonGroup).exists()).toBe(false);
		});
	});

	describe("help prop", () => {
		it("passes the help text to the k-field", () => {
			const wrapper = mount({ help: "Some help" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				help: "Some help"
			});
		});
	});

	describe("id prop", () => {
		it("passes the id to the k-field", () => {
			const wrapper = mount({ id: "methods" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				id: "methods"
			});
		});
	});

	describe("label prop", () => {
		it("passes the label to the k-field", () => {
			const wrapper = mount({ label: "Methods" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				label: "Methods"
			});
		});
	});

	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "methods" });
			expect(wrapper.findComponent(Field).props()).toMatchObject({
				name: "methods"
			});
		});
	});
});
