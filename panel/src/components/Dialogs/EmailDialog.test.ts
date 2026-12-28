import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import { types } from "@/helpers/link";
import EmailDialog from "./EmailDialog.vue";
import FormDialog from "./FormDialog.vue";

function mount(props = {}) {
	return vueMount(EmailDialog, {
		props,
		global: { stubs: { "k-form-dialog": true } }
	});
}

describe("k-email-dialog", () => {
	// props
	describe("fields prop", () => {
		it("checks the email with the pattern of the email link type", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(FormDialog).props()).toMatchObject({
				fields: {
					href: {
						pattern: types().email.pattern,
						type: "text"
					}
				}
			});
		});
	});

	// methods
	describe("input()", () => {
		it("trims the email", async () => {
			const wrapper = mount();
			const dialog = wrapper.findComponent(FormDialog);
			await dialog.vm.$emit("input", {
				href: " mail@getkirby.com ",
				title: null
			});
			expect(dialog.props()).toMatchObject({
				value: { href: "mail@getkirby.com", title: null }
			});
		});
	});
});
