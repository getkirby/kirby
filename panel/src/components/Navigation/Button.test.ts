import { describe, it, expect, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import Icon from "@/components/Misc/Icon.vue";
import Button from "./Button.vue";
import Link from "./Link.vue";

function mount(props = {}, attrs = {}, slots = {}) {
	return vueMount(Button, { props, attrs, slots });
}

// answers the requests of the Panel with the json
function respond(json: unknown = {}) {
	return vi
		.spyOn(window.panel, "request")
		.mockResolvedValue({ response: { json } } as never);
}

describe("k-button", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "BUTTON", "k-button");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("badge prop", () => {
		it("renders badge text in k-button-badge span", () => {
			const wrapper = mount({ badge: { text: "5", theme: "positive" } });
			expect(wrapper.find(".k-button-badge").text()).toBe("5");
		});

		it("uses badge theme as data-theme", () => {
			const wrapper = mount({
				badge: { text: "5", theme: "positive" },
				theme: "negative"
			});
			expect(wrapper.find(".k-button-badge").attributes("data-theme")).toBe(
				"positive"
			);
		});

		it("falls back to button theme when badge has no theme", () => {
			const wrapper = mount({ badge: { text: "5" }, theme: "negative" });
			expect(wrapper.find(".k-button-badge").attributes("data-theme")).toBe(
				"negative"
			);
		});
	});

	describe("current prop", () => {
		it("renders as aria-current attribute", () => {
			const wrapper = mount({ current: true });
			expect(wrapper.attributes("aria-current")).toBe("true");
		});
	});

	describe("disabled prop", () => {
		it("renders as aria-disabled attribute", () => {
			const wrapper = mount({ disabled: true });
			expect(wrapper.attributes("aria-disabled")).toBe("true");
		});
	});

	describe("dropdown prop", () => {
		it("renders k-button-arrow when text is set", () => {
			const wrapper = mount({ dropdown: true, text: "Menu" });
			expect(wrapper.find(".k-button-arrow").exists()).toBe(true);
		});

		it("does not render k-button-arrow without text", () => {
			const wrapper = mount({ dropdown: true });
			expect(wrapper.find(".k-button-arrow").exists()).toBe(false);
		});
	});

	describe("icon prop", () => {
		it("sets data-has-icon and renders k-button-icon when set", () => {
			const wrapper = mount({ icon: "edit" });
			expect(wrapper.attributes("data-has-icon")).toBe("true");
			expect(
				wrapper.find(".k-button-icon").findComponent(Icon).props()
			).toMatchObject({ type: "edit" });
		});

		it("omits data-has-icon and hides k-button-icon when not set", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-has-icon")).toBe("false");
			expect(wrapper.find(".k-button-icon").exists()).toBe(false);
		});
	});

	describe("request prop", () => {
		it("calls a function", async () => {
			const request = vi.fn().mockResolvedValue("done");
			const wrapper = mount({ request });
			await wrapper.trigger("click");
			await flushPromises();
			expect(request).toHaveBeenCalled();
			expect(wrapper.emitted("click")).toBeUndefined();
		});

		it("passes the options of an object", async () => {
			const request = respond();
			const wrapper = mount({
				request: { url: "my/endpoint", method: "DELETE", query: { a: "b" } }
			});
			await wrapper.trigger("click");
			expect(request).toHaveBeenCalledWith("my/endpoint", {
				external: false,
				method: "DELETE",
				query: { a: "b" }
			});
		});

		it("refuses URLs with dot segments", async () => {
			const request = respond();
			const error = vi
				.spyOn(window.panel, "error")
				.mockImplementation(() => {});
			const wrapper = mount({ request: "shop/sync/../../../api/pages/a" });
			await wrapper.trigger("click");
			await flushPromises();
			expect(request).not.toHaveBeenCalled();
			expect((error.mock.calls[0][0] as Error).message).toStrictEqual(
				"Invalid request URL: shop/sync/../../../api/pages/a"
			);
		});

		it("sends a POST request to a Panel path", async () => {
			const request = respond();
			const wrapper = mount({ request: "my/endpoint" });
			await wrapper.trigger("click");
			expect(request).toHaveBeenCalledWith("my/endpoint", {
				external: false,
				method: "POST"
			});
			expect(wrapper.emitted("click")).toBeUndefined();
		});

		it("sends absolute URLs as external requests", async () => {
			const request = respond();
			const wrapper = mount({
				request: { url: "https://example.com/hook", external: false }
			});
			await wrapper.trigger("click");
			expect(request).toHaveBeenCalledWith("https://example.com/hook", {
				external: true,
				method: "POST"
			});
		});
	});

	describe("selected prop", () => {
		it("renders as aria-selected attribute", () => {
			const wrapper = mount({ selected: true });
			expect(wrapper.attributes("aria-selected")).toBe("true");
		});
	});

	describe("size prop", () => {
		it("renders as data-size attribute", () => {
			const wrapper = mount({ size: "sm" });
			expect(wrapper.attributes("data-size")).toBe("sm");
		});
	});

	describe("text prop", () => {
		it("sets data-has-text and renders k-button-text when set", () => {
			const wrapper = mount({ text: "Save" });
			expect(wrapper.attributes("data-has-text")).toBe("true");
			expect(wrapper.find(".k-button-text").text()).toBe("Save");
		});

		it("omits data-has-text and hides k-button-text when not set", () => {
			const wrapper = mount();
			expect(wrapper.attributes("data-has-text")).toBe("false");
			expect(wrapper.find(".k-button-text").exists()).toBe(false);
		});
	});

	describe("theme prop", () => {
		it("renders as data-theme attribute", () => {
			const wrapper = mount({ theme: "positive" });
			expect(wrapper.attributes("data-theme")).toBe("positive");
		});
	});

	describe("type prop", () => {
		it("defaults to button", () => {
			const wrapper = mount();
			expect(wrapper.attributes("type")).toBe("button");
		});

		it("reflects the prop", () => {
			const wrapper = mount({ type: "submit" });
			expect(wrapper.attributes("type")).toBe("submit");
		});
	});

	describe("variant prop", () => {
		it("renders as data-variant attribute", () => {
			const wrapper = mount({ variant: "filled" });
			expect(wrapper.attributes("data-variant")).toBe("filled");
		});
	});

	// computed
	describe("attrs computed", () => {
		it("passes aria attributes through", () => {
			const wrapper = mount(
				{},
				{
					"aria-controls": "menu",
					"aria-expanded": "true",
					foo: "bar"
				}
			);
			expect(wrapper.attributes("aria-controls")).toBe("menu");
			expect(wrapper.attributes("aria-expanded")).toBe("true");
			expect(wrapper.attributes("foo")).toBeUndefined();
		});

		it("keeps aria attributes set to false", () => {
			const wrapper = mount(
				{ role: "switch" },
				{ "aria-checked": false, "aria-expanded": false }
			);
			expect(wrapper.attributes("aria-checked")).toBe("false");
			expect(wrapper.attributes("aria-expanded")).toBe("false");
		});

		it("drops aria attributes set to null or undefined", () => {
			const wrapper = mount(
				{ text: "Save" },
				{ "aria-checked": null, "aria-label": undefined }
			);
			expect(wrapper.attributes("aria-checked")).toBeUndefined();
			expect(wrapper.attributes("aria-label")).toBe("Save");
		});

		it("prefers a passed aria-label over the text", () => {
			const wrapper = mount(
				{ text: "Save" },
				{ "aria-label": "Save the page" }
			);
			expect(wrapper.attributes("aria-label")).toBe("Save the page");
		});
	});

	describe("component computed", () => {
		it("renders as a button by default", () => {
			const wrapper = mount();
			expect(wrapper.element.tagName).toBe("BUTTON");
		});

		it("renders as k-link when link prop is set", () => {
			const wrapper = mount({ disabled: true, link: "/path" });
			expect(wrapper.findComponent(Link).element).toBe(wrapper.element);
			expect(wrapper.findComponent(Link).props()).toMatchObject({
				disabled: true,
				to: "/path"
			});
		});

		it("renders as the specified element", () => {
			const wrapper = mount({ element: "a" });
			expect(wrapper.element.tagName).toBe("A");
		});

		it("element prop takes precedence over link", () => {
			const wrapper = mount({ element: "span", link: "/path" });
			expect(wrapper.element.tagName).toBe("SPAN");
		});
	});

	// methods
	describe("send()", () => {
		it("acts on the response of a Panel route", async () => {
			const json = { message: "Synced" };
			respond(json);
			const act = vi.spyOn(window.panel, "act").mockResolvedValue(undefined);
			const wrapper = mount({ request: "shop/sync" });
			await wrapper.vm.send();
			expect(act).toHaveBeenCalledWith(json);
		});

		it("disables the button and shows a loader while sending", async () => {
			let resolve: (value: unknown) => void = () => {};
			const request = vi
				.spyOn(window.panel, "request")
				.mockImplementation(() => new Promise((r) => (resolve = r)) as never);
			const wrapper = mount({ icon: "trash", request: "my/endpoint" });

			await wrapper.trigger("click");
			expect(wrapper.attributes("aria-busy")).toBe("true");
			expect(wrapper.attributes("aria-disabled")).toBe("true");
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "loader"
			});

			await wrapper.trigger("click");
			expect(request).toHaveBeenCalledTimes(1);

			resolve({ response: { json: {} } });
			await flushPromises();
			expect(wrapper.attributes("aria-busy")).toBeUndefined();
			expect(wrapper.attributes("aria-disabled")).toBeUndefined();
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "trash"
			});
		});

		it("ignores actions from absolute URLs and functions", async () => {
			const json = { message: "Hello", redirect: "https://example.com" };
			respond(json);
			const act = vi.spyOn(window.panel, "act").mockResolvedValue(undefined);

			for (const request of ["https://example.com/hook", () => json]) {
				const wrapper = mount({ request });
				await wrapper.vm.send();
			}

			expect(act).not.toHaveBeenCalled();
		});

		it("reports errors and resets", async () => {
			const error = new Error("Request failed");
			vi.spyOn(window.panel, "request").mockRejectedValue(error);
			const report = vi
				.spyOn(window.panel, "error")
				.mockImplementation(() => {});
			const wrapper = mount({ request: "my/endpoint" });

			expect(await wrapper.vm.send()).toBeUndefined();
			expect(report).toHaveBeenCalledWith(error);
			expect(wrapper.attributes("aria-busy")).toBeUndefined();
		});

		it("returns the response", async () => {
			const wrapper = mount({ request: () => "done" });
			expect(await wrapper.vm.send()).toBe("done");
		});

		it("shows a loader without icon", async () => {
			const wrapper = mount({ request: () => new Promise(() => {}) });
			expect(wrapper.find(".k-button-icon").exists()).toBe(false);
			await wrapper.trigger("click");
			expect(wrapper.findComponent(Icon).props()).toMatchObject({
				type: "loader"
			});
		});
	});

	// events
	describe("click event", () => {
		it("emits click when clicked", async () => {
			const wrapper = mount();
			await wrapper.trigger("click");
			expect(wrapper.emitted("click")).toHaveLength(1);
		});

		it("calls click prop when clicked", async () => {
			const onClick = vi.fn();
			const wrapper = mount({ click: onClick });
			await wrapper.trigger("click");
			expect(onClick).toHaveBeenCalled();
		});

		it("does not call or emit click when disabled", async () => {
			const click = vi.fn();
			const wrapper = mount({ click, disabled: true });
			await wrapper.trigger("click");
			expect(click).not.toHaveBeenCalled();
			expect(wrapper.emitted("click")).toBeUndefined();
		});

		it("does not open the dialog when disabled", async () => {
			const open = vi.spyOn(window.panel.dialog, "open");
			const wrapper = mount({ dialog: "my-dialog", disabled: true });
			await wrapper.trigger("click");
			expect(open).not.toHaveBeenCalled();
		});

		it("does not open the drawer when disabled", async () => {
			const open = vi.spyOn(window.panel.drawer, "open");
			const wrapper = mount({ disabled: true, drawer: "my-drawer" });
			await wrapper.trigger("click");
			expect(open).not.toHaveBeenCalled();
		});

		it("opens dialog when dialog prop is set", async () => {
			const open = vi
				.spyOn(window.panel.dialog, "open")
				.mockResolvedValue({} as never);
			const wrapper = mount({ dialog: "my-dialog" });
			await wrapper.trigger("click");
			expect(open).toHaveBeenCalledWith("my-dialog");
		});

		it("opens drawer when drawer prop is set", async () => {
			const open = vi
				.spyOn(window.panel.drawer, "open")
				.mockResolvedValue({} as never);
			const wrapper = mount({ drawer: "my-drawer" });
			await wrapper.trigger("click");
			expect(open).toHaveBeenCalledWith("my-drawer");
		});
	});

	describe("success event", () => {
		it("emits the response json", async () => {
			vi.spyOn(window.panel, "request").mockResolvedValue({
				response: { json: { status: "ok" }, text: '{"status":"ok"}' }
			} as never);
			const wrapper = mount({ request: "my/endpoint" });
			await wrapper.trigger("click");
			await flushPromises();
			expect(wrapper.emitted("success")).toStrictEqual([[{ status: "ok" }]]);
		});

		it("emits the response text without json", async () => {
			vi.spyOn(window.panel, "request").mockResolvedValue({
				response: { json: null, text: "OK" }
			} as never);
			const wrapper = mount({ request: "https://example.com/hook" });
			await wrapper.trigger("click");
			await flushPromises();
			expect(wrapper.emitted("success")).toStrictEqual([["OK"]]);
		});

		it("is not emitted when the request fails", async () => {
			vi.spyOn(window.panel, "error").mockImplementation(() => {});
			const wrapper = mount({
				request: () => Promise.reject(new Error("Nope"))
			});
			await wrapper.trigger("click");
			await flushPromises();
			expect(wrapper.emitted("success")).toBeUndefined();
		});
	});

	// slots
	describe("default slot", () => {
		it("sets data-has-text to true", () => {
			const wrapper = mount({}, {}, { default: "Save" });
			expect(wrapper.attributes("data-has-text")).toBe("true");
		});

		it("renders slotted content in k-button-text", () => {
			const slot = "<span>Custom</span>";
			const wrapper = mount({}, {}, { default: slot });
			expect(wrapper.find(".k-button-text").element.innerHTML).toContain(slot);
		});
	});
});
