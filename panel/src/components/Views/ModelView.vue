<script>
/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @internal
 */
export default {
	props: {
		api: String,
		blueprint: String,
		buttons: Array,
		id: String,
		link: String,
		lock: {
			type: [Boolean, Object]
		},
		next: Object,
		prev: Object,
		permissions: {
			type: Object,
			default: () => ({})
		},
		tab: {
			type: Object,
			default() {
				return {
					columns: []
				};
			}
		},
		tabs: {
			type: Array,
			default: () => []
		},
		uuid: String,
		versions: Object
	},
	data() {
		return {
			isSaved: true
		};
	},
	computed: {
		content() {
			return this.versions.changes;
		},
		diff() {
			return this.$panel.content.diff();
		},
		editor() {
			return this.lock.user.email;
		},
		hasDiff() {
			return this.$panel.content.hasDiff();
		},
		isLocked() {
			return this.lock.isLocked;
		},
		isSaving() {
			return this.$panel.content.isProcessing;
		},
		modified() {
			return this.lock.modified;
		},
		unlockApi() {
			return this.permissions.update === false ? null : this.api;
		}
	},
	watch: {
		unlockApi(newApi, oldApi) {
			// the api has changed when the editor navigated to a view
			// with the same view component, but a different model. In this
			// case, we need to unlock view for the old model.
			if (oldApi !== this.api) {
				this.unlock(oldApi);
			}
		}
	},
	mounted() {
		this.$events.on("beforeunload", this.onBeforeUnload);
		this.$events.on("content.save", this.onContentSave);
		this.$events.on("keydown.left", this.toPrev);
		this.$events.on("keydown.right", this.toNext);
		this.$events.on("model.reload", this.$reload);
		this.$events.on("model.update", this.onModelUpdate);
		this.$events.on("view.save", this.onViewSave);
	},
	unmounted() {
		this.$events.off("beforeunload", this.onBeforeUnload);
		this.$events.off("content.save", this.onContentSave);
		this.$events.off("keydown.left", this.toPrev);
		this.$events.off("keydown.right", this.toNext);
		this.$events.off("model.reload", this.$reload);
		this.$events.off("model.update", this.onModelUpdate);
		this.$events.off("view.save", this.onViewSave);

		// the view component gets discarded when a different view
		// is being opened, so let's unlock this view.
		if (this.isLocked === false) {
			this.unlock(this.unlockApi);
		}
	},
	methods: {
		onBeforeUnload(e) {
			if (this.$panel.content.isProcessing === true || this.isSaved === false) {
				e.preventDefault();
				e.returnValue = "";
			}

			// the window or tab is closed, so let's unlock this view.
			if (this.isLocked === false) {
				this.unlock(this.unlockApi);
			}
		},
		onContentSave({ api, language }) {
			if (api === this.api && language === this.$panel.language.code) {
				this.isSaved = true;
			}
		},
		async onDiscard() {
			try {
				await this.$panel.content.discard({
					api: this.api,
					language: this.$panel.language.code
				});

				this.isSaved = true;

				this.$panel.dialog.close();
				this.$panel.view.refresh();
			} catch (e) {
				this.$panel.error(e);
			}
		},
		onInput(values) {
			// the new values only exist in the form until the
			// throttled save request has written them
			this.isSaved = false;

			// update the content for the current view
			// this will also refresh the content prop
			this.$panel.content.updateLazy(values, {
				api: this.api,
				language: this.$panel.language.code
			});
		},
		onModelUpdate({ path } = {}) {
			if (path === this.api) {
				this.$panel.view.refresh();
			}
		},
		async onSubmit() {
			try {
				await this.$panel.content.publish(this.content, {
					api: this.api,
					language: this.$panel.language.code
				});

				this.isSaved = true;

				this.$panel.notification.success();
				this.$events.emit("model.update");

				// the view needs to be refreshed to get an updated set of props
				// this will also rerender fields if needed
				await this.$panel.view.refresh();
			} catch (error) {
				this.$panel.notification.error(error);
			}
		},
		onViewSave(e) {
			e?.preventDefault?.();

			this.onSubmit();
		},
		toNext(e) {
			if (this.next && e.target.localName === "body") {
				this.$go(this.next.link);
			}
		},
		toPrev(e) {
			if (this.prev && e.target.localName === "body") {
				this.$go(this.prev.link);
			}
		},
		unlock(api) {
			if (!api) {
				return;
			}

			this.$panel.content.unlockBeaconRequest({
				api: api,
				language: this.$panel.language.code
			});
		}
	}
};
</script>
