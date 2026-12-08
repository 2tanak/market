<?php

namespace Modules\Adverts\Model\Listing;

use Modules\Entity\Services\ModelFilter;

class Filter extends ModelFilter
{
    public function filter()
    {
        if ($this->request->filled('status')) {
            $this->query->where('status', $this->request->get('status'));
        }

        if ($this->request->filled('ads_category_id')) {
            $this->query->where('ads_category_id', $this->request->get('ads_category_id'));
        }

        if ($this->request->filled('q')) {
            $term = trim((string) $this->request->get('q'));

            if ($term !== '') {
                $this->query->where(function ($query) use ($term) {
                    $query->where('title', 'like', '%' . $term . '%')
                        ->orWhere('description', 'like', '%' . $term . '%');
                });
            }
        }
    }
}
