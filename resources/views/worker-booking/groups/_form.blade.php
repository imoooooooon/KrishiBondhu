{{-- Group name field (F21), shared by create and edit. $group is null when creating. --}}
<x-ui.field name="name" :label="__('Group name')" :value="$group?->name" maxlength="100" required
    :hint="__('A name farmers will see, like: Rahim\'s harvest team')" />
