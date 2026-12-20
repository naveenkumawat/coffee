<?php

namespace App\Models;

class SupportKbArticleRevision extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'support_kb_article_id',
        'title',
        'body',
        'edited_by_platform_user_id',
    ];
}
