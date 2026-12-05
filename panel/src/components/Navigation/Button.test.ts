import { describe, it, expect, vi } from "@test/unit";
import { flushPromises, mount } from "@vue/test-utils";
import Button from "./Button.vue";

describe("k-button", () => {
	// $el
	describe("element", () => {
		it.rendersAs(Button, "BUTTON", "k-button");
		it.acceptsClass(Button);
		it.acceptsStyle(Button);
		it.inheritsNoAttrs(Button);
	});

	// props
	describe("badge prop", () => {
		it("renders badge text in k-button-badge span", () => {
			const wrapper = mount(Button, {
				props: { badge: { text: "5", theme: "positive" } }
			});
			expect(wrapper.find(".k-button-badge").text()).toBe("5");
		});

		it("uses badge theme as data-theme", () => {
			const wrapper = mount(Button, {
				props: { badge: { text: "5", theme: "positive" }, theme: "negative" }
			});
			expect(wrapper.find(".k-button-badge").attributes("data-theme")).toBe(
				"positive"
			);
		});

		it("falls back to button theme when badge has no theme", () => {
			const wrapper = mount(Button, {
				props: { badge: { text: "5" }, theme: "negative" }
			});
			expect(wrapper.find(".k-button-badge").attributes("data-theme")).toBe(
				"negative"
			);
		});
	});

	describe("current prop", () => {
		it("renders as aria-current attribute", () => {
			const wrapper = mount(Button, { props: { current: true } });
			expect(wrapper.attributes("aria-current")).toBe("true");
		});
	});

	describe("disabled prop", () => {
		it("renders as aria-disabled attribute", () => {
			const wrapper = mount(Button, { props: { disabled: true } });
			expect(wrapper.attributes("aria-disabled")).toBe("true");
		});
	});

	describe("dropdown prop", () => {
		it("renders k-button-arrow when text is set", () => {
			const wrapper = mount(Button, {
				props: { dropdown: true, text: "Menu" }
			});
			expect(wrapper.find(".k-button-arrow").exists()).toBe(true);
		});

		it("does not render k-button-arrow without text", () => {
			const wrapper = mount(Button, { props: { dropdown: true } });
			expect(wrapper.find(".k-button-arrow").exists()).toBe(false);
		});
	});

	describe("icon prop", () => {
		it("sets data-has-icon and renders k-button-icon when set", () => {
			const wrapper = mount(Button, { props: { icon: "edit" } });
			expect(wrapper.attributes("data-has-icon")).toBe("true");
			expect(wrapper.find(".k-button-icon k-icon").attributes("type")).toBe(
				"edit"
			);
		});

		it("omits data-has-icon and hides k-button-icon when not set", () => {
			const wrapper = mount(Button);
			expect(wrapper.attributes("data-has-icon")).toBe("false");
			expect(wrapper.find(".k-button-icon").exists()).toBe(false);
		});
	});

	describe("request prop", () => {
		function panel(json: unknown = {}) {
			return {
				act: vi.fn(),
				request: vi.fn().mockResolvedValue({ response: { json } })
			};
		}

		it("calls a function", async () => {
			const request = vi.fn().mockResolvedValue("done");
			const wrapper = mount(Button, { props: { request } });
			await wrapper.trigger("click");
			await flushPromises();
			expect(request).toHaveBeenCalled();
			expect(wrapper.emitted("click")).toBeUndefined();
		});

		it("passes the options of an object", async () => {
			const $panel = panel();
			const wrapper = mount(Button, {
				props: {
					request: { url: "my/endpoint", method: "DELETE", query: { a: "b" } }
				},
				global: { mocks: { $panel } }
			});
			await wrapper.trigger("click");
			expect($panel.request).toHaveBeenCalledWith("my/endpoint", {
				external: false,
				method: "DELETE",
				query: { a: "b" }
			});
		});

		it("refuses URLs with dot segments", async () => {
			const $panel = { ...panel(), error: vi.fn() };
			const wrapper = mount(Button, {
				props: { request: "shop/sync/../../../api/pages/a" },
				global: { mocks: { $panel } }
			});
			await wrapper.trigger("click");
			await flushPromises();
			expect($panel.request).not.toHaveBeenCalled();
			expect($panel.error.mock.calls[0][0].message).toStrictEqual(
				"Invalid request URL: shop/sync/../../../api/pages/a"
			);
		});

		it("sends a POST request to a Panel path", async () => {
			const $panel = panel();
			const wrapper = mount(Button, {
				props: { request: "my/endpoint" },
				global: { mocks: { $panel } }
			});
			await wrapper.trigger("click");
			expect($panel.request).toHaveBeenCalledWith("my/endpoint", {
				external: false,
				method: "POST"
			});
			expect(wrapper.emitted("click")).toBeUndefined();
		});

		it("sends absolute URLs as external requests", async () => {
			const $panel = panel();
			const wrapper = mount(Button, {
				props: {
					request: { url: "https://example.com/hook", external: false }
				},
				global: { mocks: { $panel } }
			});
			await wrapper.trigger("click");
			expect($panel.request).toHaveBeenCalledWith("https://example.com/hook", {
				external: true,
				method: "POST"
			});
		});
	});

	describe("selected prop", () => {
		it("renders as aria-selected attribute", () => {
			const wrapper = mount(Button, { props: { selected: true } });
			expect(wrapper.attributes("aria-selected")).toBe("true");
		});
	});

	describe("size prop", () => {
		it("renders as data-size attribute", () => {
			const wrapper = mount(Button, { props: { size: "sm" } });
			expect(wrapper.attributes("data-size")).toBe("sm");
		});
	});

	describe("text prop", () => {
		it("sets data-has-text and renders k-button-text when set", () => {
			const wrapper = mount(Button, { props: { text: "Save" } });
			expect(wrapper.attributes("data-has-text")).toBe("true");
			expect(wrapper.find(".k-button-text").text()).toBe("Save");
		});

		it("omits data-has-text and hides k-button-text when not set", () => {
			const wrapper = mount(Button);
			expect(wrapper.attributes("data-has-text")).toBe("false");
			expect(wrapper.find(".k-button-text").exists()).toBe(false);
		});
	});

	describe("theme prop", () => {
		it("renders as data-theme attribute", () => {
			const wrapper = mount(Button, { props: { theme: "positive" } });
			expect(wrapper.attributes("data-theme")).toBe("positive");
		});
	});

	describe("type prop", () => {
		it("defaults to button", () => {
			const wrapper = mount(Button);
			expect(wrapper.attributes("type")).toBe("button");
		});

		it("reflects the prop", () => {
			const wrapper = mount(Button, { props: { type: "submit" } });
			expect(wrapper.attributes("type")).toBe("submit");
		});
	});

	describe("variant prop", () => {
		it("renders as data-variant attribute", () => {
			const wrapper = mount(Button, { props: { variant: "filled" } });
			expect(wrapper.attributes("data-variant")).toBe("filled");
		});
	});

	// computed
	describe("attrs computed", () => {
		it("passes aria attributes through", () => {
			const wrapper = mount(Button, {
				attrs: {
					"aria-controls": "menu",
					"aria-expanded": "true",
					"data-foo": "bar"
				}
			});
			expect(wrapper.attributes("aria-controls")).toBe("menu");
			expect(wrapper.attributes("aria-expanded")).toBe("true");
			expect(wrapper.attributes("data-foo")).toBeUndefined();
		});

		it("keeps aria attributes set to false", () => {
			const wrapper = mount(Button, {
				props: { role: "switch" },
				attrs: { "aria-checked": false, "aria-expanded": false }
			});
			expect(wrapper.attributes("aria-checked")).toBe("false");
			expect(wrapper.attributes("aria-expanded")).toBe("false");
		});

		it("drops aria attributes set to null or undefined", () => {
			const wrapper = mount(Button, {
				props: { text: "Save" },
				attrs: { "aria-checked": null, "aria-label": undefined }
			});
			expect(wrapper.attributes("aria-checked")).toBeUndefined();
			expect(wrapper.attributes("aria-label")).toBe("Save");
		});

		it("prefers a passed aria-label over the text", () => {
			const wrapper = mount(Button, {
				props: { text: "Save" },
				attrs: { "aria-label": "Save the page" }
			});
			expect(wrapper.attributes("aria-label")).toBe("Save the page");
		});
	});

	describe("component computed", () => {
		it("renders as a button by default", () => {
			const wrapper = mount(Button);
			expect(wrapper.element.tagName).toBe("BUTTON");
		});

		it("renders as k-link when link prop is set", () => {
			const wrapper = mount(Button, {
				props: { disabled: true, link: "/path" }
			});
			expect(wrapper.element.tagName).toBe("K-LINK");
			expect(wrapper.attributes("to")).toBe("/path");
			expect(wrapper.attributes("disabled")).toBe("true");
		});

		it("renders as the specified element", () => {
			const wrapper = mount(Button, { props: { element: "a" } });
			expect(wrapper.element.tagName).toBe("A");
		});

		it("element prop takes precedence over link", () => {
			const wrapper = mount(Button, {
				props: { element: "span", link: "/path" }
			});
			expect(wrapper.element.tagName).toBe("SPAN");
		});
	});

	// methods
	describe("send()", () => {
		it("acts on the response of a Panel route", async () => {
			const json = { message: "Synced" };
			const $panel = {
				act: vi.fn(),
				request: vi.fn().mockResolvedValue({ response: { json } })
			};
			const wrapper = mount(Button, {
				props: { request: "shop/sync" },
				global: { mocks: { $panel } }
			});
			await wrapper.vm.send();
			expect($panel.act).toHaveBeenCalledWith(json);
		});

		it("disables the button and shows a loader while sending", async () => {
			let resolve: (value: unknown) => void = () => {};
			const request = vi.fn(() => new Promise((r) => (resolve = r)));
			const wrapper = mount(Button, {
				props: { icon: "trash", request: "my/endpoint" },
				global: { mocks: { $panel: { act: vi.fn(), request } } }
			});

			await wrapper.trigger("click");
			expect(wrapper.attributes("aria-busy")).toBe("true");
			expect(wrapper.attributes("aria-disabled")).toBe("true");
			expect(wrapper.find("k-icon").attributes("type")).toBe("loader");

			await wrapper.trigger("click");
			expect(request).toHaveBeenCalledTimes(1);

			resolve({ response: { json: {} } });
			await flushPromises();
			expect(wrapper.attributes("aria-busy")).toBeUndefined();
			expect(wrapper.attributes("aria-disabled")).toBeUndefined();
			expect(wrapper.find("k-icon").attributes("type")).toBe("trash");
		});

		it("ignores actions from absolute URLs and functions", async () => {
			const json = { message: "Hello", redirect: "https://example.com" };
			const $panel = {
				act: vi.fn(),
				request: vi.fn().mockResolvedValue({ response: { json } })
			};

			for (const request of ["https://example.com/hook", () => json]) {
				const wrapper = mount(Button, {
					props: { request },
					global: { mocks: { $panel } }
				});
				await wrapper.vm.send();
			}

			expect($panel.act).not.toHaveBeenCalled();
		});

		it("reports errors and resets", async () => {
			const error = new Error("Request failed");
			const $panel = {
				error: vi.fn(),
				request: vi.fn().mockRejectedValue(error)
			};
			const wrapper = mount(Button, {
				props: { request: "my/endpoint" },
				global: { mocks: { $panel } }
			});

			expect(await wrapper.vm.send()).toBeUndefined();
			expect($panel.error).toHaveBeenCalledWith(error);
			expect(wrapper.attributes("aria-busy")).toBeUndefined();
		});

		it("returns the response", async () => {
			const wrapper = mount(Button, {
				props: { request: () => "done" }
			});
			expect(await wrapper.vm.send()).toBe("done");
		});

		it("shows a loader without icon", async () => {
			const wrapper = mount(Button, {
				props: { request: () => new Promise(() => {}) }
			});
			expect(wrapper.find(".k-button-icon").exists()).toBe(false);
			await wrapper.trigger("click");
			expect(wrapper.find("k-icon").attributes("type")).toBe("loader");
		});
	});

	// events
	describe("click event", () => {
		it("emits click when clicked", async () => {
			const wrapper = mount(Button);
			await wrapper.trigger("click");
			expect(wrapper.emitted("click")).toHaveLength(1);
		});

		it("calls click prop when clicked", async () => {
			const onClick = vi.fn();
			const wrapper = mount(Button, { props: { click: onClick } });
			await wrapper.trigger("click");
			expect(onClick).toHaveBeenCalled();
		});

		it("does not call or emit click when disabled", async () => {
			const click = vi.fn();
			const wrapper = mount(Button, { props: { click, disabled: true } });
			await wrapper.trigger("click");
			expect(click).not.toHaveBeenCalled();
			expect(wrapper.emitted("click")).toBeUndefined();
		});

		it("does not open the dialog when disabled", async () => {
			const open = vi.fn();
			const wrapper = mount(Button, {
				props: { dialog: "my-dialog", disabled: true },
				global: { mocks: { $panel: { dialog: { open } } } }
			});
			await wrapper.trigger("click");
			expect(open).not.toHaveBeenCalled();
		});

		it("does not open the drawer when disabled", async () => {
			const open = vi.fn();
			const wrapper = mount(Button, {
				props: { disabled: true, drawer: "my-drawer" },
				global: { mocks: { $panel: { drawer: { open } } } }
			});
			await wrapper.trigger("click");
			expect(open).not.toHaveBeenCalled();
		});

		it("opens dialog when dialog prop is set", async () => {
			const open = vi.fn();
			const wrapper = mount(Button, {
				props: { dialog: "my-dialog" },
				global: { mocks: { $panel: { dialog: { open } } } }
			});
			await wrapper.trigger("click");
			expect(open).toHaveBeenCalledWith("my-dialog");
		});

		it("opens drawer when drawer prop is set", async () => {
			const open = vi.fn();
			const wrapper = mount(Button, {
				props: { drawer: "my-drawer" },
				global: { mocks: { $panel: { drawer: { open } } } }
			});
			await wrapper.trigger("click");
			expect(open).toHaveBeenCalledWith("my-drawer");
		});
	});

	describe("success event", () => {
		it("emits the response json", async () => {
			const request = vi.fn().mockResolvedValue({
				response: { json: { status: "ok" }, text: '{"status":"ok"}' }
			});
			const wrapper = mount(Button, {
				props: { request: "my/endpoint" },
				global: { mocks: { $panel: { act: vi.fn(), request } } }
			});
			await wrapper.trigger("click");
			await flushPromises();
			expect(wrapper.emitted("success")).toStrictEqual([[{ status: "ok" }]]);
		});

		it("emits the response text without json", async () => {
			const request = vi.fn().mockResolvedValue({
				response: { json: null, text: "OK" }
			});
			const wrapper = mount(Button, {
				props: { request: "https://example.com/hook" },
				global: { mocks: { $panel: { act: vi.fn(), request } } }
			});
			await wrapper.trigger("click");
			await flushPromises();
			expect(wrapper.emitted("success")).toStrictEqual([["OK"]]);
		});

		it("is not emitted when the request fails", async () => {
			const wrapper = mount(Button, {
				props: { request: () => Promise.reject(new Error("Nope")) },
				global: { mocks: { $panel: { error: vi.fn() } } }
			});
			await wrapper.trigger("click");
			await flushPromises();
			expect(wrapper.emitted("success")).toBeUndefined();
		});
	});

	// slots
	describe("default slot", () => {
		it("sets data-has-text to true", () => {
			const wrapper = mount(Button, { slots: { default: "Save" } });
			expect(wrapper.attributes("data-has-text")).toBe("true");
		});

		it("renders slotted content in k-button-text", () => {
			const slot = "<span>Custom</span>";
			const wrapper = mount(Button, { slots: { default: slot } });
			expect(wrapper.find(".k-button-text").element.innerHTML).toContain(slot);
		});
	});
});
