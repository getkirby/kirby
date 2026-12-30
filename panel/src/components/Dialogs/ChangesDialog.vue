<template>
	<k-dialog v-bind="$props" class="k-changes-dialog">
		<section v-if="site">
			<k-headline>{{ $t("lock.unsaved.site") }}</k-headline>
			<k-items :items="[site]" layout="list" />
		</section>

		<section v-if="pages.length">
			<k-headline>{{ $t("lock.unsaved.pages") }}</k-headline>
			<k-items :items="pages" layout="list" />
		</section>

		<section v-if="files.length">
			<k-headline>{{ $t("lock.unsaved.files") }}</k-headline>
			<k-items :items="files" layout="list" />
		</section>

		<section v-if="users.length">
			<k-headline>{{ $t("lock.unsaved.users") }}</k-headline>
			<k-items :items="users" layout="list" />
		</section>

		<section v-if="!site && !pages.length && !files.length && !users.length">
			<k-headline>{{ $t("lock.unsaved") }}</k-headline>
			<k-empty icon="edit-line">{{ $t("lock.unsaved.empty") }}</k-empty>
		</section>
	</k-dialog>
</template>

<script>
import Dialog from "@/mixins/dialog.js";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     4.0.0
 */
export default {
	mixins: [Dialog],
	props: {
		cancelButton: {
			default: false,
			type: [Boolean, String, Object]
		},
		files: {
			type: Array,
			default: () => []
		},
		pages: {
			type: Array,
			default: () => []
		},
		site: {
			type: Object,
			default: null
		},
		size: {
			default: "medium",
			type: String
		},
		submitButton: {
			default: false,
			type: [Boolean, String, Object]
		},
		users: {
			type: Array,
			default: () => []
		}
	}
};
</script>

<style>
.k-changes-dialog section + section {
	margin-top: var(--spacing-6);
}
.k-changes-dialog .k-headline {
	margin-top: -0.5rem;
	margin-bottom: var(--spacing-3);
}
</style>
