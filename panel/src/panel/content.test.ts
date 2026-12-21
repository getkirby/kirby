import { describe, expect, it, vi, afterEach, beforeEach } from "vitest";
import { computed } from "vue";
import RequestError from "@/errors/RequestError";
import type Panel from "./panel";
import type { PanelResponse } from "./request";
import Content from "./content";

/**
 * Returns all API endpoints that have been posted to
 */
function endpoints(panel: Panel) {
	return vi.mocked(panel.api.post).mock.calls.map((call) => call[0]);
}

/**
 * Lets the lane send the requests that are next in line
 */
function flush() {
	return new Promise((resolve) => setTimeout(resolve, 0));
}

/**
 * Keeps the next API request pending until the returned function is called.
 * An aborted request fails, although the server would still finish it.
 */
function hold(panel: Panel) {
	let resolve!: () => void;

	vi.mocked(panel.api.post).mockImplementationOnce(
		(...args) =>
			new Promise((done, fail) => {
				resolve = () => done(undefined);
				(args[2] as RequestInit | undefined)?.signal?.addEventListener(
					"abort",
					() => fail(new DOMException("Aborted", "AbortError"))
				);
			})
	);

	return () => resolve();
}

/**
 * Builds the error that is thrown when another user holds the lock
 */
function lockError() {
	return new RequestError("The view is locked", {
		request: {} as Request,
		response: {
			json: { details: {}, key: "error.content.lock.notAllowed" }
		} as unknown as PanelResponse
	});
}

function createPanel({
	latest = {},
	changes = {},
	lock = {},
	permissions = {}
} = {}) {
	return {
		view: {
			props: {
				api: "/pages/test",
				lock: { isLocked: false, modified: new Date("2024-01-01"), ...lock },
				permissions,
				versions: {
					latest: { title: "Original", ...latest } as Record<string, unknown>,
					changes: { title: "Original", ...changes } as Record<string, unknown>
				}
			},
			reload: vi.fn()
		},
		language: { code: "en" },
		events: { emit: vi.fn() },
		api: {
			post: vi.fn().mockResolvedValue(undefined),
			endpoint: "/api",
			csrf: "csrf-token"
		},
		dialog: {
			open: vi.fn(),
			close: vi.fn()
		},
		url: vi.fn((path: string) => `http://test.com${path}`)
	} as unknown as Panel;
}

describe("panel.content", () => {
	describe("cancelSaving()", () => {
		it("cancels the lazy save", () => {
			const panel = createPanel();
			const content = Content(panel);
			const cancel = vi.spyOn(content.saveLazy, "cancel");
			content.cancelSaving();
			expect(cancel).toHaveBeenCalledOnce();
		});
	});

	describe("diff()", () => {
		it("returns empty object when changes match latest", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.diff()).toStrictEqual({});
		});

		it("returns changed fields", () => {
			const panel = createPanel({ changes: { title: "Updated" } });
			const content = Content(panel);
			expect(content.diff()).toStrictEqual({ title: "Updated" });
		});

		it("includes null for fields absent in changes", () => {
			const panel = createPanel({
				latest: { title: "Original", slug: "test" },
				changes: { title: "Original" }
			});
			const content = Content(panel);
			expect(content.diff()).toStrictEqual({ slug: null });
		});

		it("throws when called for another view", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(() => content.diff({ api: "/pages/other" })).toThrow(
				"Cannot get changes for another view"
			);
		});
	});

	describe("discard()", () => {
		it("does nothing when already processing", async () => {
			const panel = createPanel();
			const content = Content(panel);
			content.isProcessing = true;
			await content.discard();
			expect(panel.api.post).not.toHaveBeenCalled();
		});

		it("throws when called for another view", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await expect(content.discard({ api: "/pages/other" })).rejects.toThrow(
				"Cannot discard content from another view"
			);
		});

		it("throws when content is locked", async () => {
			const panel = createPanel({ lock: { isLocked: true } });
			const content = Content(panel);
			await expect(content.discard()).rejects.toThrow(
				"Cannot discard locked changes"
			);
		});

		it("posts discard request to API", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.discard();
			expect(panel.api.post).toHaveBeenCalledWith(
				"/pages/test/changes/discard",
				{},
				expect.objectContaining({ headers: { "x-language": "en" } })
			);
		});

		it("resets changes to latest version after discard", async () => {
			const panel = createPanel({
				latest: { title: "Published" },
				changes: { title: "Draft" }
			});
			const content = Content(panel);
			await content.discard();
			expect(content.version("changes")).toStrictEqual({
				title: "Published"
			});
		});

		it("keeps the changes of a view opened in the meantime", async () => {
			const panel = createPanel();
			const content = Content(panel);

			const done = hold(panel);
			const save = content.save({ title: "Draft" });
			const discard = content.discard();

			// the editor opens another view while the request waits
			panel.view.props = {
				...panel.view.props,
				api: "/pages/other",
				versions: {
					latest: { title: "Published" },
					changes: { title: "Unpublished" }
				}
			};

			done();
			await Promise.all([save, discard]);
			expect(content.version("changes")).toStrictEqual({
				title: "Unpublished"
			});
		});

		it("emits discard event", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.discard();
			expect(panel.events.emit).toHaveBeenCalledWith(
				"content.discard",
				expect.objectContaining({ api: "/pages/test", language: "en" })
			);
		});

		it("resets isProcessing after completion", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.discard();
			expect(content.isProcessing).toStrictEqual(false);
		});
	});

	describe("emit()", () => {
		it("emits event with content prefix and env", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.emit("save");
			expect(panel.events.emit).toHaveBeenCalledWith("content.save", {
				api: "/pages/test",
				language: "en"
			});
		});

		it("includes additional options in event payload", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.emit("publish", { values: { title: "New" } });
			expect(panel.events.emit).toHaveBeenCalledWith("content.publish", {
				values: { title: "New" },
				api: "/pages/test",
				language: "en"
			});
		});
	});

	describe("env()", () => {
		it("returns env from panel props", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.env()).toStrictEqual({
				api: "/pages/test",
				language: "en"
			});
		});

		it("overrides with custom env values", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.env({ api: "/pages/other" })).toStrictEqual({
				api: "/pages/other",
				language: "en"
			});
		});
	});

	describe("hasDiff()", () => {
		it("returns false when changes match latest", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.hasDiff()).toStrictEqual(false);
		});

		it("returns true when changes differ from latest", () => {
			const panel = createPanel({ changes: { title: "Updated" } });
			const content = Content(panel);
			expect(content.hasDiff()).toStrictEqual(true);
		});
	});

	describe("isBusy()", () => {
		it("returns whether requests are running or waiting", async () => {
			const panel = createPanel();
			const content = Content(panel);

			// reactive, so templates and computed properties can use it
			const busy = computed(() => content.isBusy());
			expect(busy.value).toStrictEqual(false);

			const done = hold(panel);
			const save = content.save({ title: "Draft" });
			expect(busy.value).toStrictEqual(true);

			done();
			await save;
			expect(busy.value).toStrictEqual(false);
		});

		it("returns false after a failed request", async () => {
			const panel = createPanel();
			const content = Content(panel);
			vi.mocked(panel.api.post).mockRejectedValueOnce(new Error("Offline"));

			await expect(content.save({ title: "Draft" })).rejects.toThrowError(
				"Offline"
			);
			expect(content.isBusy()).toStrictEqual(false);
		});
	});

	describe("isCurrent()", () => {
		it("returns true when api and language match the current view", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.isCurrent()).toStrictEqual(true);
			expect(
				content.isCurrent({ api: "/pages/test", language: "en" })
			).toStrictEqual(true);
		});

		it("returns false when api differs", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.isCurrent({ api: "/pages/other" })).toStrictEqual(false);
		});

		it("returns false when language differs", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.isCurrent({ language: "de" })).toStrictEqual(false);
		});
	});

	describe("isLocked()", () => {
		it("returns false when content is not locked", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.isLocked()).toStrictEqual(false);
		});

		it("returns true when content is locked", () => {
			const panel = createPanel({ lock: { isLocked: true } });
			const content = Content(panel);
			expect(content.isLocked()).toStrictEqual(true);
		});
	});

	describe("lock()", () => {
		it("returns lock state from panel view props", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.lock()).toStrictEqual(panel.view.props.lock);
		});

		it("throws when accessing lock for another view", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(() => content.lock({ api: "/pages/other" })).toThrow(
				"The lock state cannot be detected for content from another view"
			);
		});
	});

	describe("lockDialog()", () => {
		it("opens the lock dialog", () => {
			const panel = createPanel();
			const content = Content(panel);
			const lock = { isLocked: true, modified: new Date() };
			content.lockDialog(lock);
			expect(panel.dialog.open).toHaveBeenCalledWith(
				expect.objectContaining({
					component: "k-lock-alert-dialog",
					props: { lock }
				})
			);
		});

		it("reloads view when dialog is closed", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.lockDialog({ isLocked: true, modified: new Date() });
			const { on } = vi.mocked(panel.dialog.open).mock.calls[0][0] as {
				on: Record<string, () => void>;
			};
			on.close();
			expect(panel.view.reload).toHaveBeenCalledOnce();
		});
	});

	describe("merge()", () => {
		it("merges values into changes", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.merge({ title: "New Title" });
			expect(content.version("changes")).toStrictEqual({
				title: "New Title"
			});
		});

		it("returns the merged changes", () => {
			const panel = createPanel();
			const content = Content(panel);
			const result = content.merge({ title: "New Title" });
			expect(result).toStrictEqual({ title: "New Title" });
		});

		it("preserves existing changes when merging", () => {
			const panel = createPanel({ changes: { title: "Draft", slug: "draft" } });
			const content = Content(panel);
			content.merge({ title: "Updated" });
			expect(content.version("changes")).toStrictEqual({
				title: "Updated",
				slug: "draft"
			});
		});

		it("throws when called for another view", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(() =>
				content.merge({ title: "New" }, { api: "/pages/other" })
			).toThrow("The content in another view cannot be merged");
		});

		it("keeps the identity of the changes object", () => {
			const panel = createPanel();
			const content = Content(panel);
			const before = content.version("changes");
			content.merge({ title: "New Title" });
			expect(content.version("changes")).toBe(before);
		});

		it("does not touch the latest version after a discard", async () => {
			const panel = createPanel({
				latest: { title: "Published" },
				changes: { title: "Draft" }
			});
			const content = Content(panel);
			await content.discard();
			content.merge({ title: "Typed after discarding" });
			expect(content.version("latest")).toStrictEqual({ title: "Published" });
		});

		it("does not touch the latest version after a publish", async () => {
			const panel = createPanel({
				latest: { title: "Published" },
				changes: { title: "Draft" }
			});
			const content = Content(panel);
			await content.publish();
			content.merge({ title: "Typed after publishing" });
			expect(content.version("latest")).toStrictEqual({ title: "Draft" });
		});
	});

	describe("publish()", () => {
		it("does nothing when already processing", async () => {
			const panel = createPanel();
			const content = Content(panel);
			content.isProcessing = true;
			await content.publish();
			expect(panel.api.post).not.toHaveBeenCalled();
		});

		it("throws when called for another view", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await expect(
				content.publish({}, { api: "/pages/other" })
			).rejects.toThrow("Cannot publish content from another view");
		});

		it("posts publish request with merged values", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.publish({ title: "Published" });
			expect(panel.api.post).toHaveBeenCalledWith(
				"/pages/test/changes/publish",
				expect.objectContaining({ title: "Published" }),
				expect.objectContaining({ headers: { "x-language": "en" } })
			);
		});

		it("updates latest version to current changes after publish", async () => {
			const panel = createPanel({ changes: { title: "Draft" } });
			const content = Content(panel);
			await content.publish();
			expect(content.version("latest")).toStrictEqual({
				title: "Draft"
			});
		});

		it("keeps the latest version of a view opened in the meantime", async () => {
			const panel = createPanel();
			const content = Content(panel);

			const done = hold(panel);
			const save = content.save({ title: "Draft" });
			const publish = content.publish();

			// the editor opens another view while the request waits
			panel.view.props = {
				...panel.view.props,
				api: "/pages/other",
				versions: {
					latest: { title: "Published" },
					changes: { title: "Unpublished" }
				}
			};

			done();
			await Promise.all([save, publish]);
			expect(content.version("latest")).toStrictEqual({
				title: "Published"
			});
		});

		it("emits publish event", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.publish({ title: "Published" });
			expect(panel.events.emit).toHaveBeenCalledWith(
				"content.publish",
				expect.objectContaining({ api: "/pages/test" })
			);
		});

		it("resets isProcessing after completion", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.publish();
			expect(content.isProcessing).toStrictEqual(false);
		});
	});

	describe("renewLock()", () => {
		it("replaces the lock's modified timestamp with a new date", () => {
			const panel = createPanel();
			const content = Content(panel);
			const before = content.lock().modified;
			content.renewLock();
			expect(content.lock().modified).not.toBe(before);
		});
	});

	describe("request()", () => {
		it.each(["discard", "publish"] as const)(
			"sends %s after the running save",
			async (method) => {
				const panel = createPanel();
				const content = Content(panel);

				// an aborted save would still be written by the server,
				// so the request has to wait for it instead
				const done = hold(panel);
				const save = content.save({ title: "Draft" });
				const request = content[method]();
				await flush();
				expect(endpoints(panel)).toStrictEqual(["/pages/test/changes/save"]);

				done();
				await Promise.all([save, request]);
				expect(endpoints(panel)).toStrictEqual([
					"/pages/test/changes/save",
					`/pages/test/changes/${method}`
				]);
			}
		);

		it("keeps a waiting request of another kind", async () => {
			const panel = createPanel();
			const content = Content(panel);

			const done = hold(panel);
			const first = content.save({ title: "First" });
			const publish = content.publish();
			const second = content.save({ title: "Second" });

			done();
			await Promise.all([first, publish, second]);
			expect(endpoints(panel)).toStrictEqual([
				"/pages/test/changes/save",
				"/pages/test/changes/publish",
				"/pages/test/changes/save"
			]);
		});

		it("replaces a waiting save of the same view", async () => {
			const panel = createPanel();
			const content = Content(panel);

			const done = hold(panel);
			const first = content.save({ title: "First" });
			const second = content.save({ title: "Second" });
			const third = content.save({ title: "Third" });

			done();
			await Promise.all([first, second, third]);

			expect(
				vi.mocked(panel.api.post).mock.calls.map((call) => call[1])
			).toStrictEqual([{ title: "First" }, { title: "Third" }]);
		});

		it("keeps a waiting save of another view", async () => {
			const panel = createPanel();
			const content = Content(panel);

			const done = hold(panel);
			const first = content.save({ title: "First" });
			const second = content.save({ title: "Second" }, { language: "de" });
			const third = content.save({ title: "Third" }, { api: "/pages/other" });
			const fourth = content.save({ title: "Fourth" });

			done();
			await Promise.all([first, second, third, fourth]);

			expect(
				vi.mocked(panel.api.post).mock.calls.map((call) => call[1])
			).toStrictEqual([
				{ title: "First" },
				{ title: "Second" },
				{ title: "Third" },
				{ title: "Fourth" }
			]);
		});

		it("sends the next request after a failed one", async () => {
			const panel = createPanel();
			const content = Content(panel);
			vi.mocked(panel.api.post).mockRejectedValueOnce(new Error("Offline"));

			const save = content.save({ title: "Draft" });
			const publish = content.publish();

			await expect(save).rejects.toThrowError("Offline");
			await publish;
			expect(endpoints(panel)).toStrictEqual([
				"/pages/test/changes/save",
				"/pages/test/changes/publish"
			]);
		});
	});

	describe("save()", () => {
		it("posts save request to API", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.save({ title: "Draft" });
			expect(panel.api.post).toHaveBeenCalledWith(
				"/pages/test/changes/save",
				{ title: "Draft" },
				expect.objectContaining({ silent: true })
			);
		});

		it("renews lock after saving", async () => {
			const panel = createPanel();
			const content = Content(panel);
			const before = content.lock().modified;
			await content.save({});
			expect(content.lock().modified).not.toBe(before);
		});

		it("returns true when the changes have been written", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await expect(content.save({ title: "Draft" })).resolves.toBe(true);
		});

		it("returns false when a newer save request took over", async () => {
			const panel = createPanel();
			const content = Content(panel);

			const done = hold(panel);
			const first = content.save({ title: "First" });
			const second = content.save({ title: "Second" });
			const third = content.save({ title: "Third" });

			// the newer save writes the latest state instead
			await expect(second).resolves.toBe(false);

			done();
			await Promise.all([first, third]);
			expect(panel.events.emit).toHaveBeenCalledTimes(2);
		});

		it("returns false and opens the lock dialog when the view got locked", async () => {
			const panel = createPanel();
			const content = Content(panel);
			vi.mocked(panel.api.post).mockRejectedValue(lockError());

			await expect(content.save({ title: "Draft" })).resolves.toBe(false);
			expect(panel.dialog.open).toHaveBeenCalledOnce();
		});

		it("rethrows any other error", async () => {
			const panel = createPanel();
			const content = Content(panel);
			vi.mocked(panel.api.post).mockRejectedValue(new Error("Offline"));

			await expect(content.save({ title: "Draft" })).rejects.toThrowError(
				"Offline"
			);
		});

		it("emits save event with values", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.save({ title: "Draft" });
			expect(panel.events.emit).toHaveBeenCalledWith(
				"content.save",
				expect.objectContaining({ values: { title: "Draft" } })
			);
		});

		it("waits for the API request before emitting the save event", async () => {
			const panel = createPanel();
			const content = Content(panel);

			// keep the request pending so we can observe the state in between
			let resolveRequest: () => void;
			(panel.api.post as ReturnType<typeof vi.fn>).mockReturnValue(
				new Promise<void>((resolve) => (resolveRequest = resolve))
			);

			const promise = content.save({ title: "Draft" });

			// flush pending microtasks
			await new Promise((resolve) => setTimeout(resolve, 0));

			// the event must not be emitted while the request is still pending
			expect(panel.events.emit).not.toHaveBeenCalledWith(
				"content.save",
				expect.anything()
			);

			resolveRequest!();
			await promise;

			// once the request is done, the event is emitted
			expect(panel.events.emit).toHaveBeenCalledWith(
				"content.save",
				expect.objectContaining({ values: { title: "Draft" } })
			);
		});
	});

	describe("saveLazy()", () => {
		beforeEach(() => {
			vi.useFakeTimers();
		});

		afterEach(() => {
			vi.useRealTimers();
		});

		it("fires the first call immediately", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.saveLazy({ title: "Draft" });
			expect(panel.api.post).toHaveBeenCalledTimes(1);
		});

		it("throttles rapid subsequent calls", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.saveLazy({ title: "First" });
			content.saveLazy({ title: "Second" });
			content.saveLazy({ title: "Third" });
			expect(panel.api.post).toHaveBeenCalledTimes(1);
		});

		it("fires a trailing call after the throttle delay", async () => {
			const panel = createPanel();
			const content = Content(panel);
			content.saveLazy({ title: "First" });
			content.saveLazy({ title: "Second" });
			await vi.advanceTimersByTimeAsync(500);
			expect(panel.api.post).toHaveBeenCalledTimes(2);
		});
	});

	describe("unlock()", () => {
		it("sends the unlock request for the current view", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await expect(content.unlock()).resolves.toBe(true);
			expect(panel.api.post).toHaveBeenCalledWith(
				"/pages/test/changes/unlock",
				{},
				expect.objectContaining({ silent: true })
			);
		});

		it("does not save when there are no pending changes", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await content.unlock();
			expect(endpoints(panel)).toStrictEqual(["/pages/test/changes/unlock"]);
		});

		it("persists pending changes before releasing the lock", async () => {
			const panel = createPanel({ changes: { title: "Updated" } });
			const content = Content(panel);
			await expect(content.unlock()).resolves.toBe(true);

			// the changes must be written before the lock is released,
			// otherwise a late save would rewrite the lock we just released
			expect(endpoints(panel)).toStrictEqual([
				"/pages/test/changes/save",
				"/pages/test/changes/unlock"
			]);
		});

		it("does not release the lock when the view got locked in the meantime", async () => {
			const panel = createPanel({ changes: { title: "Updated" } });
			const content = Content(panel);
			vi.mocked(panel.api.post).mockRejectedValue(lockError());

			await expect(content.unlock()).resolves.toBe(false);

			// staying on the current view keeps both the changes and the lock,
			// so nothing is lost and the call can simply be repeated
			expect(endpoints(panel)).toStrictEqual(["/pages/test/changes/save"]);

			// the lock dialog already reports the case, so `unlock` must not
			// raise a second error on top of it
			expect(panel.dialog.open).toHaveBeenCalledOnce();
		});

		it("waits for a running save before releasing the lock", async () => {
			const panel = createPanel();
			const content = Content(panel);

			// a save that finishes after the unlock would lock the view again
			const done = hold(panel);
			const save = content.save({ title: "Draft" });
			const unlock = content.unlock();
			await flush();
			expect(endpoints(panel)).toStrictEqual(["/pages/test/changes/save"]);

			done();
			await Promise.all([save, unlock]);
			expect(endpoints(panel)).toStrictEqual([
				"/pages/test/changes/save",
				"/pages/test/changes/unlock"
			]);
		});

		it("ignores failed unlock requests", async () => {
			// the lock will be released after the configured timeout anyway
			const panel = createPanel();
			const content = Content(panel);
			vi.mocked(panel.api.post).mockRejectedValue(new Error("Offline"));

			await expect(content.unlock()).resolves.toBe(true);
		});

		it("skips the diff check for another view", async () => {
			// changes can only be detected for the current view
			const panel = createPanel({ changes: { title: "Updated" } });
			const content = Content(panel);
			await content.unlock({ api: "/pages/other" });
			expect(endpoints(panel)).toStrictEqual(["/pages/other/changes/unlock"]);
		});

		it("sends no requests without update permission", async () => {
			const panel = createPanel({
				changes: { title: "Updated" },
				permissions: { update: false }
			});
			const content = Content(panel);
			await expect(content.unlock()).resolves.toBe(true);
			expect(endpoints(panel)).toStrictEqual([]);
		});

		it("sends no requests when the view is locked", async () => {
			const panel = createPanel({
				changes: { title: "Updated" },
				lock: { isLocked: true }
			});
			const content = Content(panel);
			await expect(content.unlock()).resolves.toBe(true);
			expect(endpoints(panel)).toStrictEqual([]);
		});
	});

	describe("unlockBeaconRequest()", () => {
		it("uses sendBeacon with correctly constructed URL", () => {
			const panel = createPanel();
			const content = Content(panel);
			const sendBeacon = vi.fn().mockReturnValue(true);
			vi.stubGlobal("navigator", { sendBeacon });
			content.unlockBeaconRequest();
			expect(panel.url).toHaveBeenCalledWith("/api/pages/test/changes/unlock", {
				csrf: "csrf-token",
				language: "en"
			});
			expect(sendBeacon).toHaveBeenCalledOnce();
			expect(panel.api.post).not.toHaveBeenCalled();
		});

		it("unlocks after the running and waiting requests", async () => {
			const panel = createPanel();
			const content = Content(panel);
			const sendBeacon = vi.fn().mockReturnValue(true);
			vi.stubGlobal("navigator", { sendBeacon });

			// a save that finishes after the unlock would lock the view again
			const done = hold(panel);
			const first = content.save({ title: "First" });
			const second = content.save({ title: "Second" });
			content.unlockBeaconRequest();
			await flush();
			expect(endpoints(panel)).toStrictEqual(["/pages/test/changes/save"]);

			done();
			await Promise.all([first, second]);
			await flush();
			expect(endpoints(panel)).toStrictEqual([
				"/pages/test/changes/save",
				"/pages/test/changes/save",
				"/pages/test/changes/unlock"
			]);
			expect(sendBeacon).not.toHaveBeenCalled();
		});

		it("falls back to regular request when sendBeacon is not queued", () => {
			const panel = createPanel();
			const content = Content(panel);
			vi.stubGlobal("navigator", {
				sendBeacon: vi.fn().mockReturnValue(false)
			});
			content.unlockBeaconRequest();
			expect(panel.api.post).toHaveBeenCalledWith(
				"/pages/test/changes/unlock",
				{},
				expect.objectContaining({ silent: true })
			);
		});
	});

	describe("update()", () => {
		it("merges values and saves", async () => {
			const panel = createPanel();
			const content = Content(panel);
			await expect(content.update({ title: "New Title" })).resolves.toBe(true);
			expect(panel.api.post).toHaveBeenCalledWith(
				"/pages/test/changes/save",
				expect.objectContaining({ title: "New Title" }),
				expect.any(Object)
			);
		});
	});

	describe("updateLazy()", () => {
		beforeEach(() => {
			vi.useFakeTimers();
		});

		afterEach(() => {
			vi.useRealTimers();
		});

		it("merges values before scheduling save", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.updateLazy({ title: "Lazy Title" });
			expect(content.version("changes")).toStrictEqual({
				title: "Lazy Title"
			});
		});

		it("fires the first call immediately", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.updateLazy({ title: "Draft" });
			expect(panel.api.post).toHaveBeenCalledTimes(1);
		});

		it("throttles rapid subsequent calls", () => {
			const panel = createPanel();
			const content = Content(panel);
			content.updateLazy({ title: "First" });
			content.updateLazy({ title: "Second" });
			content.updateLazy({ title: "Third" });
			expect(panel.api.post).toHaveBeenCalledTimes(1);
		});

		it("fires a trailing call after the throttle delay", async () => {
			const panel = createPanel();
			const content = Content(panel);
			content.updateLazy({ title: "First" });
			content.updateLazy({ title: "Second" });
			await vi.advanceTimersByTimeAsync(500);
			expect(panel.api.post).toHaveBeenCalledTimes(2);
		});
	});

	describe("version()", () => {
		it("returns the latest version", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.version("latest")).toStrictEqual(
				(panel.view.props.versions as Record<string, Record<string, unknown>>)
					.latest
			);
		});

		it("returns the changes version", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.version("changes")).toStrictEqual(
				(panel.view.props.versions as Record<string, Record<string, unknown>>)
					.changes
			);
		});
	});

	describe("versions()", () => {
		it("returns all versions from panel view props", () => {
			const panel = createPanel();
			const content = Content(panel);
			expect(content.versions()).toStrictEqual(panel.view.props.versions);
		});
	});
});
