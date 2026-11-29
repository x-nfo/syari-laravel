<?php

namespace App\Filament\Resources\ActivityLogs\Schemas;

use App\Models\Activity;
use App\Support\AuditRegistry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class ActivityLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Ringkasan Aktivitas')
                ->columns(3)
                ->schema([
                    TextEntry::make('created_at')
                        ->label('Waktu')
                        ->formatStateUsing(static function (mixed $state): string {
                            $timestamp = $state instanceof \DateTimeInterface
                                ? Carbon::instance($state)
                                : ($state !== null ? Carbon::parse($state) : null);

                            if ($timestamp === null) {
                                return '-';
                            }

                            return $timestamp->setTimezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB';
                        }),

                    TextEntry::make('log_name')
                        ->label('Kategori')
                        ->badge()
                        ->formatStateUsing(static fn (?string $state): string => AuditRegistry::logLabel($state))
                        ->color(static fn (?string $state): string => AuditRegistry::logColor($state)),

                    TextEntry::make('event')
                        ->label('Peristiwa')
                        ->badge()
                        ->formatStateUsing(static fn (?string $state): string => AuditRegistry::eventLabel($state))
                        ->color(static fn (?string $state): string => AuditRegistry::eventColor($state)),

                    TextEntry::make('description')
                        ->label('Deskripsi')
                        ->columnSpan(2)
                        ->weight('semibold'),

                    TextEntry::make('subjectLabel')
                        ->label('Objek Terdampak')
                        ->state(static fn (Activity $record): string => $record->subjectLabel()),

                    TextEntry::make('causer.name')
                        ->label('Pelaku')
                        ->placeholder('Sistem'),

                    TextEntry::make('causer.email')
                        ->label('Email Pelaku')
                        ->placeholder('-'),

                    TextEntry::make('properties.ip_address')
                        ->label('Alamat IP')
                        ->placeholder('-'),
                ]),

            Section::make('Perubahan Data')
                ->description('Nilai lama dan nilai baru yang tercatat pada aktivitas ini.')
                ->visible(static fn (Activity $record): bool => $record->changes() !== [])
                ->schema([
                    TextEntry::make('changes_table')
                        ->hiddenLabel()
                        ->html()
                        ->state(static fn (Activity $record): HtmlString => self::renderChanges($record)),
                ]),

            Section::make('Metadata Teknis')
                ->collapsed()
                ->columns(2)
                ->schema([
                    TextEntry::make('subject_type')
                        ->label('Tipe Objek (Morph)')
                        ->placeholder('-')
                        ->copyable(),

                    TextEntry::make('subject_id')
                        ->label('ID Objek')
                        ->placeholder('-'),

                    TextEntry::make('causer_type')
                        ->label('Tipe Pelaku (Morph)')
                        ->placeholder('-'),

                    TextEntry::make('properties.user_agent')
                        ->label('User Agent')
                        ->placeholder('-')
                        ->columnSpanFull()
                        ->copyable(),
                ]),
        ]);
    }

    private static function renderChanges(Activity $record): HtmlString
    {
        $rows = '';

        foreach ($record->changes() as $attribute => $change) {
            $label = e(AuditRegistry::attributeLabel($record->subject_type, $attribute));
            $old = e($change['old']);
            $new = e($change['new']);

            $rows .= '<tr style="border-bottom:1px solid #e5e7eb;">'
                .'<td style="padding:8px 12px;font-weight:600;vertical-align:top;">'.$label.'</td>'
                .'<td style="padding:8px 12px;color:#9ca3af;text-decoration:line-through;vertical-align:top;">'.$old.'</td>'
                .'<td style="padding:8px 12px;color:#047857;font-weight:600;vertical-align:top;">'.$new.'</td>'
                .'</tr>';
        }

        return new HtmlString(
            '<div style="overflow-x:auto;">'
            .'<table style="width:100%;border-collapse:collapse;font-size:13px;">'
            .'<thead><tr style="text-align:left;background:#f9fafb;">'
            .'<th style="padding:8px 12px;">Atribut</th>'
            .'<th style="padding:8px 12px;">Sebelum</th>'
            .'<th style="padding:8px 12px;">Sesudah</th>'
            .'</tr></thead>'
            .'<tbody>'.$rows.'</tbody>'
            .'</table>'
            .'</div>'
        );
    }
}
