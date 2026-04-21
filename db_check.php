<?php
try {
    echo "CollectionUser Missing Role: " . DB::table('collection_user')->whereNull('role')->count() . "\n";
    echo "DocumentUser Missing Role: " . DB::table('document_user')->whereNull('role')->count() . "\n";

    // Check for empty string too just in case
    echo "CollectionUser Empty Role: " . DB::table('collection_user')->where('role', '')->count() . "\n";

    // Department tables might have similar issues
    echo "CollectionDept Missing Perm: " . DB::table('collection_department')->whereNull('permission')->count() . "\n";
    echo "DocumentDept Missing Perm: " . DB::table('document_department')->whereNull('permission')->count() . "\n";

} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
exit();
