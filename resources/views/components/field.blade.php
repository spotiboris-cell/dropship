@props(['name', 'label', 'type' => 'text', 'class' => 'col-span-6', 'value' => null])
<div class="flex flex-col gap-1.5 {{ $class }}">
    <label for="{{ $name }}" class="font-semibold">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $value ?? old($name) }}" @error($name) aria-invalid="true" aria-describedby="{{ $name }}-greska" @enderror {{ $attributes->class(['min-h-14.5 w-full min-w-0 rounded-[20px] border-2 bg-white px-5 text-lg', 'border-danger' => $errors->has($name), 'border-white' => ! $errors->has($name)]) }}>
    @error($name)<span id="{{ $name }}-greska" class="text-[15px] font-medium text-danger">{{ $message }}</span>@enderror
</div>
