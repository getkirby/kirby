<script>
import StateModal from "@/components/View/StateModal.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	extends: StateModal,
	computed: {
		state() {
			return this.$panel.dialog;
		}
	}
};
</script>
