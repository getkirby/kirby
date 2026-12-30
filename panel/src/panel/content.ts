import { computed, reactive, ref } from "vue";
import type ModelView from "@/components/Views/ModelView.vue";
import RequestError from "@/errors/RequestError";
import lane from "@/helpers/lane";
import { isObject, length } from "@/helpers/object";
import throttle from "@/helpers/throttle";
import type Dialog from "./dialog";
import type Panel from "./panel";

type Env = {
	api: string;
	language: string | null;
};

type Lock = {
	isLocked: boolean;
	modified: Date | string | null;
};

type VersionId = "latest" | "changes";
type Versions = Record<VersionId, Record<string, unknown>>;

type ModelViewProps = Required<InstanceType<typeof ModelView>["$props"]>;

const isLockRequestError = (
	error: unknown
): error is RequestError & { details: Lock } => {
	return (
		error instanceof RequestError &&
		error.key?.startsWith("error.content.lock") === true
	);
};

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     5.0.0
 */
export default function Content(panel: Panel) {
	function props(): ModelViewProps {
		return panel.view.props as ModelViewProps;
	}

	/**
	 * Cached diff between the latest and the changes version
	 */
	const diff = computed(() => {
		const versions = props().versions as Versions;
		const diff: Record<string, unknown> = {};

		for (const field in versions.changes) {
			const changed = JSON.stringify(versions.changes[field]);
			const original = JSON.stringify(versions.latest[field]);

			if (changed !== original) {
				diff[field] = versions.changes[field];
			}
		}

		// find all fields that have been present in the original content
		// but have been removed from the current content
		for (const field in versions.latest) {
			if (versions.changes[field] === undefined) {
				diff[field] = null;
			}
		}

		return diff;
	});

	// content requests run one after another: the server would
	// still finish a request that the browser aborted
	const requests = lane();

	// content requests that are running or waiting
	const pending = ref(0);

	const content = reactive({
		/**
		 * Cancel any scheduled save requests
		 */
		cancelSaving(): void {
			// cancel any scheduled save requests
			this.saveLazy.cancel();
		},

		dialog: undefined as ReturnType<typeof Dialog> | undefined,

		/**
		 * Returns an object with all changed fields
		 */
		diff(env?: Partial<Env>): Record<string, unknown> {
			// changes can only be computed for the current view
			if (this.isCurrent(env) === false) {
				throw new Error("Cannot get changes for another view");
			}

			return diff.value;
		},

		/**
		 * Removes all unpublished changes
		 */
		async discard(env?: Partial<Env>): Promise<void> {
			if (this.isProcessing === true) {
				return;
			}

			// Only discard changes from the current view
			if (this.isCurrent(env) === false) {
				throw new Error("Cannot discard content from another view");
			}

			// Check the lock state to determine if we can discard
			if (this.isLocked(env) === true) {
				throw new Error("Cannot discard locked changes");
			}

			// the editor might open another view
			// while the request waits for its turn
			env = this.env(env);

			// Cancel any scheduled save requests.
			// The discard request will throw those
			// changes away anyway.
			this.cancelSaving();

			// Start processing the request
			this.isProcessing = true;

			try {
				await this.request("discard", {}, env);

				// update the props for the current view
				if (this.isCurrent(env) === true) {
					this.versions().changes = { ...this.version("latest") };
				}

				this.emit("discard", {}, env);
			} catch (error) {
				// handle locked states
				if (isLockRequestError(error) === true) {
					return this.lockDialog(error.details);
				}

				// let our regular error handler take over
				throw error;
			} finally {
				this.isProcessing = false;
			}
		},

		/**
		 * Emit a custom content event
		 * and add the api and language properties
		 */
		emit(
			event: string,
			options: Record<string, unknown> = {},
			env?: Partial<Env>
		): void {
			panel.events.emit("content." + event, {
				...options,
				...this.env(env)
			});
		},

		/**
		 * Ensure a consistent environment object
		 * with api and language properties
		 */
		env(env: Partial<Env> = {}): Env {
			return {
				api: props().api,
				language: panel.language.code,
				...env
			};
		},

		/**
		 * Whether there are any changes
		 */
		hasDiff(env?: Partial<Env>): boolean {
			return length(this.diff(env)) > 0;
		},

		/**
		 * Whether content requests are running or waiting
		 *
		 * @since 6.1.0
		 */
		isBusy(): boolean {
			return pending.value > 0;
		},

		/**
		 * Whether the api endpoint belongs to the current view
		 */
		isCurrent(env?: Partial<Env>): boolean {
			const given = this.env(env);
			const current = this.env();
			return current.api === given.api && current.language === given.language;
		},

		/**
		 * Whether the current view is locked
		 */
		isLocked(env?: Partial<Env>): boolean {
			return this.lock(env)?.isLocked ?? false;
		},

		/**
		 * Whether content is currently being discarded, saved or published
		 */
		isProcessing: false,

		/**
		 * Get the lock state for the current view
		 */
		lock(env?: Partial<Env>): Lock {
			if (this.isCurrent(env) === false) {
				throw new Error(
					"The lock state cannot be detected for content from another view"
				);
			}

			return props().lock as Lock;
		},

		/**
		 * Updates the lock's modified timestamp after a successful save
		 */
		renewLock(env?: Partial<Env>): void {
			this.lock(env).modified = new Date();
		},

		/**
		 * Opens the lock dialog to inform the current editor
		 * about edits from another user
		 */
		lockDialog(lock: Lock): void {
			this.dialog = panel.dialog;
			this.dialog.open({
				component: "k-lock-alert-dialog",
				props: {
					lock
				},
				on: {
					close: () => {
						this.dialog = undefined;
						panel.view.reload();
					}
				}
			});
		},

		/**
		 * Merge new content changes with the
		 * original values and update the view props
		 */
		merge(
			values: Record<string, unknown> = {},
			env?: Partial<Env>
		): Record<string, unknown> {
			if (this.isCurrent(env) === false) {
				throw new Error("The content in another view cannot be merged");
			}

			if (isObject(values) === false) {
				values = {};
			}

			return Object.assign(this.versions().changes, values);
		},

		/**
		 * Publishes any changes
		 */
		async publish(
			values: Record<string, unknown> = {},
			env?: Partial<Env>
		): Promise<void> {
			if (this.isProcessing === true) {
				return;
			}

			if (this.isCurrent(env) === false) {
				throw new Error("Cannot publish content from another view");
			}

			// the editor might open another view
			// while the request waits for its turn
			env = this.env(env);

			// Cancel any scheduled save requests.
			// The publish request will submit the
			// latest state of the form again.
			this.cancelSaving();

			// Start processing the request
			this.isProcessing = true;

			// Send updated values to API
			try {
				await this.request("publish", this.merge(values, env), env);

				// close the dialog if it is still open
				this.dialog?.close();

				// update the props for the current view
				if (this.isCurrent(env) === true) {
					this.versions().latest = { ...this.version("changes") };
				}

				this.emit("publish", { values }, env);
			} catch (error) {
				// handle locked states
				if (isLockRequestError(error) === true) {
					return this.lockDialog(error.details);
				}

				throw error;
			} finally {
				this.isProcessing = false;
			}
		},

		/**
		 * Simplified request handler for all content API requests
		 *
		 * @returns Whether the request has been sent, `false` when
		 * a newer one replaced it before it was sent
		 */
		async request(
			method: "discard" | "publish" | "save" | "unlock" = "save",
			values: Record<string, unknown> = {},
			env?: Partial<Env>
		): Promise<boolean> {
			const { api, language } = this.env(env);

			const options: RequestInit & { silent?: boolean } = {
				headers: language !== null ? { "x-language": language } : {}
			};

			if (method === "save" || method === "unlock") {
				options.silent = true;
			}

			pending.value++;

			// a waiting request is replaced by a newer one of the
			// same kind for the same view, saves send the whole form
			try {
				// await the response so the request method call isn't
				// resolved before the content is actually persisted
				return await requests(`${method}:${api}:${language}`, () =>
					panel.api.post(
						api + "/changes/" + method,
						values,
						options as Record<string, unknown>
					)
				);
			} finally {
				pending.value--;
			}
		},

		/**
		 * Saves any changes
		 *
		 * @returns Whether the changes have been written
		 */
		async save(
			values: Record<string, unknown> = {},
			env?: Partial<Env>
		): Promise<boolean> {
			// cancel any scheduled save requests,
			// this one carries the latest values
			this.cancelSaving();

			try {
				// a newer save request has taken over
				// and will write the latest state instead
				if ((await this.request("save", values, env)) === false) {
					return false;
				}

				// close the dialog if it is still open
				this.dialog?.close();

				// update the lock timestamp
				if (this.isCurrent(env) === true) {
					this.renewLock(env);
				}

				this.emit("save", { values }, env);

				return true;
			} catch (error) {
				// handle locked states
				if (isLockRequestError(error) === true) {
					this.lockDialog(error.details);
					return false;
				}

				throw error;
			}
		},

		/**
		 * Placeholder for throttled function that gets added
		 * at the end of the file
		 */
		saveLazy: undefined! as ReturnType<
			typeof throttle<[Record<string, unknown>?, Partial<Env>?]>
		>,

		/**
		 * Releases the content lock without discarding changes.
		 * Called when the editor navigates away from the view.
		 *
		 * @returns Whether the lock has been released
		 */
		async unlock(env?: Partial<Env>): Promise<boolean> {
			const { permissions } = props();

			if (
				this.isCurrent(env) === true &&
				(this.isLocked(env) === true || permissions?.update === false)
			) {
				return true;
			}

			// persist any pending changes before releasing the lock, so that
			// the changes cannot be dropped or the lock left behind
			// due to a save that finishes after the unlock request.
			// changes can only be detected for the current view
			if (this.isCurrent(env) === true && this.hasDiff(env) === true) {
				// abort the unlock when the changes could not be written:
				// the view got locked in the meantime or a newer save
				// request took over. Both cases are already reported by
				// `save`, so they must not be raised again here.
				if ((await this.update({}, env)) !== true) {
					return false;
				}
			}

			// fail silently because the lock will be released after the configured timeout
			await this.unlockPostRequest(env).catch(() => {});

			return true;
		},

		/**
		 * Sends the unlock request for the given view.
		 * Use sendBeacon for reliability during page unload. Browsers
		 * guarantee delivery even when the page is being closed.
		 */
		unlockBeaconRequest(env?: Partial<Env>): void {
			// unlock after the running and waiting content requests,
			// a save that finishes later would lock the view again
			if (this.isBusy() === true) {
				this.unlockPostRequest(env).catch(() => {});
				return;
			}

			const { api, language } = this.env(env);

			this.cancelSaving();

			// Build the URL with csrf and language as query params.
			// sendBeacon cannot set custom headers.
			const url = panel.url(`${panel.api.endpoint}${api}/changes/unlock`, {
				csrf: panel.api.csrf,
				language
			});

			// sendBeacon returns true if the request was successfully queued.
			if (navigator.sendBeacon(url) === true) {
				return;
			}

			// Fall back to a regular request if sendBeacon wasn't queued.
			// Fail silently to avoid blocking the unload event
			this.unlockPostRequest(env).catch(() => {});
		},

		/**
		 * Sends the unlock request for the given view
		 * as a regular API request
		 */
		async unlockPostRequest(env?: Partial<Env>): Promise<void> {
			this.cancelSaving();

			await this.request("unlock", {}, env);
		},

		/**
		 * Updates the form values of the current view
		 *
		 * @returns Whether the changes have been written
		 */
		async update(
			values: Record<string, unknown> = {},
			env?: Partial<Env>
		): Promise<boolean> {
			return await this.save(this.merge(values, env), env);
		},

		/**
		 * Updates the form values of the current view with a delay
		 */
		updateLazy(values: Record<string, unknown> = {}, env?: Partial<Env>): void {
			this.saveLazy(this.merge(values, env), env);
		},

		/**
		 * Returns a specific version of the content
		 */
		version(versionId: VersionId): Record<string, unknown> {
			return this.versions()[versionId];
		},

		/**
		 * Returns all versions of the content
		 */
		versions(): Versions {
			return props().versions as Versions;
		}
	});

	// create a delayed version of save
	// that we can use in the input event
	content.saveLazy = throttle(content.save, 500, {
		leading: true,
		trailing: true
	});

	return content;
}
