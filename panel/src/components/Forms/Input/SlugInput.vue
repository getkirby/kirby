<template>
	<k-string-input
		v-bind="$props"
		:class="['k-slug-input', $attrs.class]"
		:spellcheck="false"
		:style="$attrs.style"
		:value="slug"
		autocomplete="off"
		@blur="onBlur"
		@compositionend="onCompositionEnd"
		@compositionstart="composing = true"
		@input="onInput"
	/>
</template>

<script>
import StringInput, { props as StringInputProps } from "./StringInput.vue";

export const props = {
	mixins: [StringInputProps],
	props: {
		// unset unused props
		autocomplete: null,
		spellcheck: null,

		/**
		 * Allow only specific characters for slug generation
		 */
		allow: {
			type: String,
			default: ""
		},
		/**
		 * Values of other form inputs available for slug generation
		 */
		formData: {
			type: Object,
			default: () => ({})
		},
		/**
		 * Name of the input to generate the slug from
		 */
		sync: {
			type: String
		}
	}
};

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	extends: StringInput,
	mixins: [props],
	emits: ["input"],
	data() {
		return {
			composing: false,
			slug: "",
			slugs: this.$helper.object.isEmpty(this.$panel.language.rules)
				? this.$panel.system.slugs
				: this.$panel.language.rules,
			syncValue: null
		};
	},
	watch: {
		formData: {
			handler(newValue) {
				if (this.disabled) {
					return false;
				}

				if (!this.sync || newValue[this.sync] === undefined) {
					return false;
				}

				if (newValue[this.sync] == this.syncValue) {
					return false;
				}

				this.syncValue = newValue[this.sync];
				this.update(this.sluggify(this.syncValue));
			},
			deep: true
		},
		value(newValue) {
			newValue ??= "";

			// ignore the input's own slug coming back as value
			if (newValue === this.sluggify(this.slug)) {
				return;
			}

			this.slug = this.sluggify(newValue);

			if (this.slug !== newValue) {
				this.$emit("input", this.slug);
			}
		}
	},
	created() {
		// don't emit on mount, it would create unsaved changes
		// and sync would replace a custom slug
		this.slug = this.sluggify(this.value);
		this.syncValue = this.formData[this.sync];
	},
	methods: {
		onBlur() {
			// trim what was kept at the edges while typing
			this.slug = this.sluggify(this.slug);
		},
		onCompositionEnd(event) {
			this.composing = false;
			this.onInput(event.target.value);
		},
		onInput(value) {
			// changing the input would break dead keys and IMEs
			if (this.composing === true) {
				return;
			}

			// don't trim while typing, otherwise separators and
			// allowed characters could never be typed at the end
			const slug = this.sluggify(value, false);

			// update the DOM ourselves to keep the caret in place,
			// Vue would move it to the end or skip unchanged slugs
			if (this.$el.value !== slug) {
				const before = this.$el.value.slice(0, this.$el.selectionEnd);
				const caret = this.sluggify(before, false).length;

				this.$el.value = slug;
				this.$el.setSelectionRange(caret, caret);
			}

			this.update(slug);
		},
		sluggify(value, trim = true) {
			return this.$helper.slug(
				value,
				[this.slugs, this.$panel.system.ascii],
				this.allow,
				"-",
				trim
			);
		},
		update(slug) {
			this.slug = slug;

			// the input may show untrimmed edges while typing,
			// but only ever emits the trimmed slug
			this.$emit("input", this.sluggify(slug));
		}
	}
};
</script>
