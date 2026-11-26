<?php

namespace App\Policies;

use App\Models\Cluster;
use App\Models\Participant;

class ClusterPolicy
{
    /**
     * Any participant may retitle, move or break up any cluster while the team is grouping.
     */
    public function update(Participant $participant, Cluster $cluster): bool
    {
        return $cluster->board->phase->allowsClustering();
    }

    public function delete(Participant $participant, Cluster $cluster): bool
    {
        return $this->update($participant, $cluster);
    }
}
