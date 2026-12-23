<?php

namespace Pterodactyl\Http\Requests\Admin;

use Illuminate\Validation\Validator;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Stage09\ProvisioningPolicy;

class ServerFormRequest extends AdminFormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->input('start_on_completion') === 'on') {
            $this->merge(['start_on_completion' => '1']);
        }
    }

    public function rules(): array
    {
        $rules = Server::getRules();
        unset($rules['status']);
        $rules['description'][] = 'nullable';
        $rules['node_id'] = 'bail|required|integer|exists:nodes,id';
        $rules['nest_id'] = 'bail|required|integer|exists:nests,id';
        $rules['egg_id'] = 'bail|required|integer|exists:eggs,id';
        $rules['allocation_id'] = 'bail|required|integer|min:1|max:4294967295';
        $rules['allocation_additional'] = 'sometimes|array|max:1024';
        $rules['allocation_additional.*'] = 'bail|required|integer|min:1|max:4294967295|distinct|different:allocation_id';
        $rules['environment'] = 'sometimes|array';
        $rules['environment.*'] = 'nullable|string';
        $rules['image'] = 'required_without:custom_image|nullable|string|max:191';
        $rules['custom_image'] = 'sometimes|nullable|string|max:191';
        $rules['reviewed_provisioning'] = 'accepted';
        $rules['start_on_completion'] = 'sometimes|boolean';

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $imageField = $this->filled('custom_image') ? 'custom_image' : 'image';
            if (!ProvisioningPolicy::image($this->input($imageField))) {
                $validator->errors()->add($imageField, 'Enter a valid Docker image reference.');
            }

            if (!Egg::query()->whereKey($this->input('egg_id'))->where('nest_id', $this->input('nest_id'))->exists()) {
                $validator->errors()->add('egg_id', 'The selected egg does not belong to this nest.');
            }

            $allocationFields = ['allocation_id' => (int) $this->input('allocation_id')];
            foreach ($this->input('allocation_additional', []) as $index => $id) {
                $allocationFields["allocation_additional.$index"] = (int) $id;
            }
            $available = Allocation::query()->whereIn('id', array_values($allocationFields))
                ->where('node_id', $this->input('node_id'))->whereNull('server_id')->pluck('id')->flip();
            foreach ($allocationFields as $field => $id) {
                if (!$available->has($id)) {
                    $validator->errors()->add($field, 'This allocation is unavailable on the selected node.');
                }
            }
        });
    }
}
