import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import DialogText from "@/components/Dialogs/Elements/Text.vue";
import type { DialogState } from "@/panel/dialog";
import Drawer from "./Drawer.vue";
import UserTotpDrawer from "./UserTotpDrawer.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(UserTotpDrawer, {
		props: {
			qr: "<svg></svg>",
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

describe("k-user-totp-drawer", () => {
	beforeEach(() => {
		window.panel.translation.set({
			data: { "login.totp.disable.confirm": "Disable codes for {user}?" }
		});
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Drawer, "k-user-totp-drawer");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// methods
	describe("disable()", () => {
		it("asks an admin for their password with the email of the user", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({
				isEnabled: true,
				user: { email: "o'brien@example.com" }
			});

			wrapper.vm.disable();

			const dialog = open.mock.calls[0][0] as DialogState;
			expect(dialog.component).toBe("k-form-dialog");
			expect(render(dialog.props.text).text()).toBe(
				"Disable codes for o'brien@example.com?"
			);
		});

		it("does not render HTML in the email of the user", () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({
				isEnabled: true,
				user: { email: "<img src=x>@example.com" }
			});

			wrapper.vm.disable();

			const text = render((open.mock.calls[0][0] as DialogState).props.text);
			expect(text.find("img").exists()).toBe(false);
			expect(text.text()).toBe("Disable codes for <img src=x>@example.com?");
		});
	});
});
