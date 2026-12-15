import { describe, expect, it, vi } from "vitest";
import Modal, { defaults } from "./modal";
import Panel from "./panel";

describe("panel.modal", () => {
	describe("state", () => {
		it("should have a default state", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			const state = {
				component: null,
				id: null,
				isLoading: false,
				on: {},
				path: null,
				props: {},
				query: {},
				referrer: null
			};

			expect(modal.key()).toStrictEqual("test");
			expect(modal.state()).toStrictEqual(state);
		});
	});

	describe("cancel()", () => {
		it("should emit cancel event", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let cancelled = false;

			await modal.open({
				component: "k-test",
				on: {
					cancel() {
						cancelled = true;
					}
				}
			});

			expect(modal.isOpen).toStrictEqual(true);
			expect(cancelled).toStrictEqual(false);

			modal.cancel();

			expect(cancelled).toStrictEqual(true);
		});

		it("should do nothing when not open", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let cancelled = false;

			modal.on.cancel = () => {
				cancelled = true;
			};

			await modal.cancel();

			expect(cancelled).toStrictEqual(false);
		});
	});

	describe("close()", () => {
		it("should close the modal", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let closed = false;

			await modal.open({
				component: "k-test",
				on: {
					close() {
						closed = true;
					}
				}
			});

			expect(modal.isOpen).toStrictEqual(true);

			await modal.close();

			expect(modal.isOpen).toStrictEqual(false);
			expect(closed).toStrictEqual(true);
		});

		it("should do nothing when not open", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			await modal.close();

			expect(modal.isOpen).toStrictEqual(false);
		});

		it("should do nothing when id does not match", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			await modal.open({ component: "k-test" });

			await modal.close("other-id");

			expect(modal.isOpen).toStrictEqual(true);
		});
	});

	describe("focus()", () => {
		it("should focus the first input of the topmost modal", () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			document.body.innerHTML = `
				<div class="k-test-portal">
					<form class="k-test"><input name="previous"></form>
					<form class="k-test"><input name="current"></form>
				</div>
			`;

			modal.focus();

			expect(document.activeElement?.getAttribute("name")).toStrictEqual(
				"current"
			);
		});

		it("should focus the given input", () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			document.body.innerHTML = `
				<div class="k-test-portal">
					<form class="k-test"><input name="a"><input name="b"></form>
				</div>
			`;

			modal.focus("b");

			expect(document.activeElement?.getAttribute("name")).toStrictEqual("b");
		});

		it("should fall back to the portal without a modal form", () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			document.body.innerHTML = `
				<div class="k-test-portal"><input name="custom"></div>
			`;

			modal.focus();

			expect(document.activeElement?.getAttribute("name")).toStrictEqual(
				"custom"
			);
		});
	});

	describe("goTo()", () => {
		it("should do nothing for an unknown id", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			await modal.open({ component: "k-test" });

			modal.goTo("unknown");

			expect(modal.component).toStrictEqual("k-test");
		});
	});

	describe("input()", () => {
		it("should do nothing when not open", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			modal.input({ foo: "bar" });

			expect(modal.props).toStrictEqual({});
		});

		it("should change value", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let input: unknown = null;

			await modal.open({
				component: "k-test",
				on: {
					input(value) {
						input = value;
					}
				}
			});

			// eslint-disable-next-line @typescript-eslint/no-explicit-any
			modal.input("foo" as any);

			expect(modal.props.value).toStrictEqual("foo");
			expect(modal.value).toStrictEqual("foo");
			expect(input).toStrictEqual("foo");
		});
	});

	describe("listeners()", () => {
		it("should include built-in handlers", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const listeners = modal.listeners();

			expect(typeof listeners.cancel).toStrictEqual("function");
			expect(typeof listeners.close).toStrictEqual("function");
			expect(typeof listeners.input).toStrictEqual("function");
			expect(typeof listeners.submit).toStrictEqual("function");
			expect(typeof listeners.success).toStrictEqual("function");
		});
	});

	describe("open()", () => {
		it("should not set isOpen when no component is given", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			await modal.open({});

			expect(modal.isOpen).toStrictEqual(false);
		});

		it("should emit open event", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let opened = false;

			await modal.open({
				component: "k-test",
				on: {
					open() {
						opened = true;
					}
				}
			});

			expect(modal.isOpen).toStrictEqual(true);
			expect(opened).toStrictEqual(true);
		});

		it("should close a previous notification", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			panel.notification.error("Foo");

			expect(modal.isOpen).toStrictEqual(false);
			expect(panel.notification.isOpen).toStrictEqual(true);

			await modal.open({ component: "k-test" });

			expect(modal.isOpen).toStrictEqual(true);
			expect(panel.notification.isOpen).toStrictEqual(false);
		});

		it("should not close a previous notification on re-open", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			await modal.open({ component: "k-test" });

			panel.notification.error("Test");

			expect(panel.notification.isOpen).toStrictEqual(true);

			await modal.open({ component: "k-test" });

			expect(panel.notification.isOpen).toStrictEqual(true);
		});
	});

	describe("reload()", () => {
		it("should return false when no path is set", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			expect(await modal.reload()).toStrictEqual(false);
		});
	});

	describe("set()", () => {
		it("should assign a unique id", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			modal.set({ component: "k-test" });

			expect(modal.id).toBeTypeOf("string");
		});
	});

	describe("submit()", () => {
		it("should call submit listener", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let submitted = false;

			await modal.open({
				component: "k-test",
				on: {
					submit() {
						submitted = true;
					}
				}
			});

			await modal.submit({});

			expect(submitted).toStrictEqual(true);
		});

		it("should fall back to the current value when called without arguments", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let submitted: unknown;

			await modal.open({
				component: "k-test",
				props: { value: { title: "hello" } },
				on: {
					submit(value) {
						submitted = value;
					}
				}
			});

			await modal.submit();

			expect(submitted).toStrictEqual({ title: "hello" });
		});

		it("should close when no submit handler and no path", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			await modal.open({ component: "k-test" });

			expect(modal.isOpen).toStrictEqual(true);

			await modal.submit({});

			expect(modal.isOpen).toStrictEqual(false);
		});

		it("should ask for the changes of a composed view", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const post = vi.spyOn(panel, "post").mockResolvedValue({ test: {} });

			vi.spyOn(panel, "act").mockResolvedValue(undefined);

			panel.view.path = "system";
			panel.view.query = { tab: "a" };
			panel.view.slots = { default: ["System"] };

			await modal.open({ component: "k-test", path: "dialogs/test" });
			await modal.submit({});

			expect(post).toHaveBeenCalledWith(
				"dialogs/test",
				{},
				{ headers: { "x-panel-view": "system?tab=a" } }
			);
		});

		it("should not ask for changes of other views", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const post = vi.spyOn(panel, "post").mockResolvedValue({ test: {} });

			vi.spyOn(panel, "act").mockResolvedValue(undefined);

			panel.view.path = "site";

			await modal.open({ component: "k-test", path: "dialogs/test" });
			await modal.submit({});

			expect(post).toHaveBeenCalledWith("dialogs/test", {}, { headers: {} });
		});

		it("should do nothing when already loading", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let submitted = false;

			await modal.open({
				component: "k-test",
				on: {
					submit() {
						submitted = true;
					}
				}
			});

			modal.isLoading = true;
			await modal.submit({});

			expect(submitted).toStrictEqual(false);
		});
	});

	describe("success()", () => {
		it("should send a notification", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			modal.success({ message: "Test" });

			expect(panel.notification.message).toStrictEqual("Test");
			expect(panel.notification.theme).toStrictEqual("positive");
		});

		it("should emit panel events", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const emitted: string[] = [];

			panel.events.on("success", () => {
				emitted.push("success");
			});

			panel.events.on("user.deleted", () => {
				emitted.push("user.deleted");
			});

			modal.success({ event: "user.deleted" });

			expect(emitted).toStrictEqual(["user.deleted", "success"]);
		});

		it("should close the modal", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			await modal.open({ component: "k-test" });

			expect(modal.isOpen).toStrictEqual(true);

			modal.success({});

			expect(modal.isOpen).toStrictEqual(false);
		});

		it("should call success listener", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			let succeeded = false;

			await modal.open({
				component: "k-test",
				on: {
					success() {
						succeeded = true;
					}
				}
			});

			modal.success({});

			expect(succeeded).toStrictEqual(true);
		});

		it("should handle string success as notification", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());

			modal.success("Well done");

			expect(panel.notification.message).toStrictEqual("Well done");
			expect(panel.notification.theme).toStrictEqual("positive");
		});

		it("should reload the view and emit success for string success", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const act = vi.spyOn(panel, "act").mockResolvedValue(undefined);
			const emitted: unknown[] = [];

			panel.events.on("success", (success: unknown) => {
				emitted.push(success);
			});

			modal.success("Well done");

			expect(act).toHaveBeenCalledWith({
				message: "Well done",
				redirect: undefined,
				reload: true
			});
			expect(emitted).toStrictEqual([{ message: "Well done" }]);
		});

		it("should patch a composed view instead of reloading it", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const act = vi.spyOn(panel, "act").mockResolvedValue(undefined);
			const patch = vi.spyOn(panel.view, "patch").mockImplementation(() => {});

			modal.success({ patch: { "root.default.0": "After" } });

			expect(patch).toHaveBeenCalledWith({ "root.default.0": "After" });
			expect(act).toHaveBeenCalledWith({
				patch: { "root.default.0": "After" },
				redirect: undefined,
				reload: false
			});
		});

		it("should close all modals when patching a composed view", async () => {
			const panel = Panel.create(app);
			vi.spyOn(panel, "act").mockResolvedValue(undefined);
			vi.spyOn(panel.view, "patch").mockImplementation(() => {});

			await panel.drawer.open({ component: "k-test-drawer" });
			await panel.dialog.open({ component: "k-first-dialog" });
			await panel.dialog.open({ component: "k-second-dialog" });

			panel.dialog.success({ patch: { "root.default.0": "After" } });

			expect(panel.dialog.isOpen).toStrictEqual(false);
			expect(panel.dialog.history.isEmpty()).toStrictEqual(true);
			expect(panel.drawer.isOpen).toStrictEqual(false);
		});

		it("should skip panel success event when emit is false", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const emitted: string[] = [];

			panel.events.on("success", () => {
				emitted.push("success");
			});

			modal.success({ emit: false });

			expect(emitted).toStrictEqual([]);
		});

		it("should emit multiple panel events", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const emitted: string[] = [];

			panel.events.on("user.created", () => {
				emitted.push("user.created");
			});

			panel.events.on("page.created", () => {
				emitted.push("page.created");
			});

			modal.success({ event: ["user.created", "page.created"], emit: false });

			expect(emitted).toStrictEqual(["user.created", "page.created"]);
		});

		it("should reload the view unless redirected", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const act = vi.spyOn(panel, "act").mockResolvedValue(undefined);

			modal.success({ message: "Saved" });

			expect(act).toHaveBeenCalledWith({
				message: "Saved",
				redirect: undefined,
				reload: true
			});
		});

		it("should use the legacy route as redirect", async () => {
			const panel = Panel.create(app);
			const modal = Modal(panel, "test", defaults());
			const act = vi.spyOn(panel, "act").mockResolvedValue(undefined);

			modal.success({ route: "pages/a" });

			expect(act).toHaveBeenCalledWith({
				redirect: "pages/a",
				reload: true,
				route: "pages/a"
			});
		});
	});
});
