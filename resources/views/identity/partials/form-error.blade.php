@error('form')
    <div role="alert" class="mb-4 rounded-md border-2 border-red-800 bg-red-50 p-3 text-base text-red-900">
        <span class="font-semibold">Problem:</span> {{ $message }}
    </div>
@enderror
