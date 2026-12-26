<form method="GET" action="{{ route('report-templates.index') }}"
                class="flex flex-wrap items-end gap-3 p-5 bg-white border border-gray-200 rounded-xl">
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Jabatan yang dinilai</label>
                    <select name="role" onchange="this.form.submit()"
                        class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                        @foreach ($roles as $key => $label)
                            <option value="{{ $key }}" {{ $role === $key ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block mb-1 text-xs font-medium text-gray-500">Bulan</label>
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}"
                        onchange="this.form.submit()" class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                </div>
                @if ($isSuperadmin)
                    <div>
                        <label class="block mb-1 text-xs font-medium text-gray-500">Divisi</label>
                        <select name="division" onchange="this.form.submit()"
                            class="px-3 py-2 text-sm border border-gray-300 rounded-lg">
                            @foreach ($divisions as $key => $label)
                                <option value="{{ $key }}" {{ $divisionKey === $key ? 'selected' : '' }}>
                                    {{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </form>
