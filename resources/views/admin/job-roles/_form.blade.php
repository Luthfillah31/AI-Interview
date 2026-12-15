@php
    $initialRubric = old('rubric', $jobRole->rubric_json ?? [
        [
            'name' => 'Problem Solving & Architecture',
            'weight' => 50,
            'anchors' => [
                '1' => 'Cannot articulate system boundaries or trade-offs.',
                '2' => 'Describes basic happy-path flow without failure handling.',
                '3' => 'Explains trade-offs, bottlenecks, and basic monitoring.',
                '4' => 'Designs resilient systems with clear metrics and failure recovery.',
            ],
        ],
        [
            'name' => 'Technical Execution & Debugging',
            'weight' => 50,
            'anchors' => [
                '1' => 'Relies on guesswork; no structured debugging approach.',
                '2' => 'Uses logs ad-hoc without isolating root causes.',
                '3' => 'Systematically reproduces issues and verifies fixes.',
                '4' => 'Combines telemetry, tests, and root-cause prevention.',
            ],
        ],
    ]);
@endphp

<div class="space-y-6" x-data="{ items: @js(array_values($initialRubric)) }">
    <div class="bg-white border border-slate-200 rounded-lg p-5 space-y-4">
        <div>
            <label for="title" class="block text-sm font-medium text-slate-700">Role Title</label>
            <input type="text" name="title" id="title" required
                   value="{{ old('title', $jobRole->title ?? '') }}"
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>

        <div>
            <label for="description" class="block text-sm font-medium text-slate-700">Job Description</label>
            <textarea name="description" id="description" rows="4" required
                      class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">{{ old('description', $jobRole->description ?? '') }}</textarea>
        </div>

        <div class="max-w-xs">
            <label for="max_questions" class="block text-sm font-medium text-slate-700">Max Core Questions</label>
            <input type="number" name="max_questions" id="max_questions" min="1" max="20" required
                   value="{{ old('max_questions', $jobRole->max_questions ?? 5) }}"
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-lg p-5 space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">4-Point Competency Rubric</h2>
                <p class="text-xs text-slate-500">Define competencies, percentage weights, and concrete scoring anchors (1 to 4).</p>
            </div>
            <button type="button"
                    @click="items.push({ name: '', weight: 25, anchors: { 1: '', 2: '', 3: '', 4: '' } })"
                    class="px-3 py-1.5 rounded-md border border-slate-300 text-xs font-medium text-slate-700 hover:bg-slate-50">
                + Add Competency
            </button>
        </div>

        <div class="space-y-4">
            <template x-for="(item, index) in items" :key="index">
                <div class="border border-slate-200 rounded-md p-4 space-y-3 bg-slate-50/50">
                    <div class="flex items-start gap-4">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-slate-700">Competency Name</label>
                            <input type="text" :name="`rubric[${index}][name]`" x-model="item.name" required
                                   class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm">
                        </div>
                        <div class="w-28">
                            <label class="block text-xs font-medium text-slate-700">Weight (%)</label>
                            <input type="number" min="1" max="100" :name="`rubric[${index}][weight]`" x-model="item.weight" required
                                   class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm">
                        </div>
                        <button type="button" x-show="items.length > 1" @click="items.splice(index, 1)"
                                class="mt-6 text-xs text-red-600 hover:text-red-800 font-medium">
                            Remove
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <template x-for="level in [1, 2, 3, 4]" :key="level">
                            <div>
                                <label class="block text-xs font-medium text-slate-600" x-text="`Score ${level} Anchor`"></label>
                                <input type="text" :name="`rubric[${index}][anchors][${level}]`" x-model="item.anchors[level]" required
                                       class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <div class="flex items-center gap-3">
        <button type="submit" class="px-4 py-2 rounded-md bg-slate-900 text-white text-sm font-medium hover:bg-slate-800">
            Save Job Role
        </button>
        <a href="{{ route('admin.job-roles.index') }}" class="text-sm text-slate-600 hover:text-slate-900">Cancel</a>
    </div>
</div>
