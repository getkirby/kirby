<template>
	<k-lab-form>
		<k-lab-examples class="k-lab-input-examples">
			<k-lab-example label="Default">
				<k-checkbox-input
					:checked="checked"
					name="checkbox"
					@input="checked = $event"
				/>
			</k-lab-example>

			<k-lab-example label="Autofocus">
				<k-checkbox-input
					:autofocus="true"
					:checked="checked"
					@input="checked = $event"
				/>
			</k-lab-example>

			<k-lab-example label="Required">
				<k-checkbox-input
					:checked="checked"
					:required="true"
					@input="checked = $event"
				/>
			</k-lab-example>

			<k-lab-example label="Focus" class="k-lab-input-examples-focus">
				<k-checkbox-input
					ref="input"
					:checked="checked"
					@input="checked = $event"
				/>
				<k-button text="Focus" variant="filled" @click="$refs.input.focus()" />
			</k-lab-example>

			<k-lab-example label="Disabled">
				<k-checkbox-input
					:checked="checked"
					:disabled="true"
					@input="checked = $event"
				/>
			</k-lab-example>

			<k-lab-example label="Label">
				<k-checkbox-input
					:checked="checked"
					label="Option"
					@input="checked = $event"
				/>
			</k-lab-example>

			<k-lab-example label="Label & Info">
				<k-checkbox-input
					:checked="checked"
					info="This is some info text"
					label="Option"
					@input="checked = $event"
				/>
			</k-lab-example>
		</k-lab-examples>
	</k-lab-form>
</template>

<script>
export default {
	data() {
		return {
			checked: false
		};
	}
};
</script>
