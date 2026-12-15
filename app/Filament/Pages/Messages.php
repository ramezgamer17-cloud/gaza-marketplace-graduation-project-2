<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Messages extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'المحادثات';

    protected static ?string $title = 'المحادثات الفورية';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.messages';
}
