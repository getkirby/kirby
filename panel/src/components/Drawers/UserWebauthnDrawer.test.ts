import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import DialogText from "@/components/Dialogs/Elements/Text.vue";
import type { DialogState } from "@/panel/dialog";
import Drawer from "./Drawer.vue";
import UserWebauthnDrawer from "./UserWebauthnDrawer.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(UserWebauthnDrawer, {
		props: {
			registration: {},
			user: { email: "test@getkirby.com" },
			...props
		},
		attrs,
		global: { stubs: { "k-drawer": true } }
	});
}

/**
 * Renders the text of the dialog
 */
function render(text: unknown) {
	return vueMount(DialogText, { props: { text: text as string } });
}

describe("k-user-webauthn-drawer", () => {
	beforeEach(() => {
		window.panel.translation.set({
			data: { "login.webauthn.remove.confirm": "Remove the passkey of {user}?" }
		});
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Drawer, "k-user-webauthn-drawer");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// methods
	describe("onRemove()", () => {
		it("asks an admin for their password with the email of the user", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ user: { email: "o'brien@example.com" } });

			wrapper.vm.onRemove("a");

			const dialog = open.mock.calls[0][0] as DialogState;
			expect(dialog.component).toBe("k-form-dialog");
			expect(render(dialog.props.text).text()).toBe(
				"Remove the passkey of o'brien@example.com?"
			);
		});

		it("does not render HTML in the email of the user", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ user: { email: "<img src=x>@example.com" } });

			wrapper.vm.onRemove("a");

			const text = render((open.mock.calls[0][0] as DialogState).props.text);
			expect(text.find("img").exists()).toBe(false);
			expect(text.text()).toBe(
				"Remove the passkey of <img src=x>@example.com?"
			);
		});
	});
});
