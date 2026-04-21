<?php

// Simulate PermissionService logic
class PermissionSimulator
{

    public function getActionsFromDefault(?string $default): array
    {
        $default = $default ?? 'view';
        echo "Processing default: '{$default}'\n";
        return match ($default) {
            'edit' => [
                'can_view' => true,
                'can_comment' => true,
                'can_edit' => true,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
            'comment' => [
                'can_view' => true,
                'can_comment' => true,
                'can_edit' => false,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
            'view' => [
                'can_view' => true,
                'can_comment' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
            default => [
                'can_view' => false,
                'can_comment' => false,
                'can_edit' => false,
                'can_delete' => false,
                'can_manage_permissions' => false,
            ],
        };
    }

    public function test()
    {
        $values = ['edit', 'comment', 'view', 'no_access', null, 'Edit', 'EDIT', ''];
        foreach ($values as $val) {
            $res = $this->getActionsFromDefault($val);
            echo "Result for '{$val}': " . json_encode($res) . "\n";
        }
    }
}

$sim = new PermissionSimulator();
$sim->test();
