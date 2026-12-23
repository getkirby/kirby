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
			return this.$panel.drawer;
		}
	},
	methods: {
		props(drawer) {
			return {
				...StateModal.methods.props.call(this, drawer),
				breadcrumb: this.state.breadcrumb,
				current: this.isCurrent(drawer)
			};
		}
	}
};
</script>
