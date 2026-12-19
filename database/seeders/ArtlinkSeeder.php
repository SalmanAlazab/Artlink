<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Models\Artwork;
use App\Modules\Catalog\Models\Category;
use App\Modules\Contact\Models\ContactChannel;
use App\Modules\Designers\Models\Designer;
use Illuminate\Database\Seeder;

final class ArtlinkSeeder extends Seeder
{
    public function run(): void
    {
        $catBrand = Category::query()->updateOrCreate(
            ['slug' => 'brand-identity'],
            [
                'name_ar'        => 'الهوية البصرية',
                'name_en'        => 'Brand Identity',
                'description_ar' => 'تصميم الشعارات وأنظمة الهوية البصرية المتكاملة',
                'description_en' => 'Logos and complete visual identity guidelines',
                'sort_order'     => 1,
                'is_active'      => true,
            ],
        );

        $catUiUx = Category::query()->updateOrCreate(
            ['slug' => 'ui-ux'],
            [
                'name_ar'        => 'تصميم واجهات وتجربة',
                'name_en'        => 'UI / UX Design',
                'description_ar' => 'تطبيقات الويب والموبايل بتجربة مستخدم سلسة',
                'description_en' => 'Web and mobile interfaces crafted for clarity',
                'sort_order'     => 2,
                'is_active'      => true,
            ],
        );

        $catPackaging = Category::query()->updateOrCreate(
            ['slug' => 'packaging'],
            [
                'name_ar'        => 'تصميم التغليف',
                'name_en'        => 'Packaging Design',
                'description_ar' => 'عبوات وتغليف احترافي يعكس قيمة المنتج',
                'description_en' => 'Tactile packaging systems that elevate brands',
                'sort_order'     => 3,
                'is_active'      => true,
            ],
        );

        $noura = Designer::query()->updateOrCreate(
            ['slug' => 'noura-alharbi'],
            [
                'display_name_ar' => 'نورة الحربي',
                'display_name_en' => 'Noura Al-Harbi',
                'specialty_ar'    => 'مصممة هويات بصرية وتايبوغرافي عربي',
                'specialty_en'    => 'Brand Identity & Arabic Typography Designer',
                'bio_ar'          => 'أصمم هويات بصرية خالدة تجمع بين الحداثة والخط العربي الأصيل.',
                'bio_en'          => 'Crafting timeless visual identities bridging minimalism with Arabic lettering.',
                'city_ar'         => 'الرياض',
                'city_en'         => 'Riyadh',
                'avatar_path'     => '/assets/images/placeholder-artwork.svg',
                'is_verified'     => true,
                'is_active'       => true,
            ],
        );

        $tariq = Designer::query()->updateOrCreate(
            ['slug' => 'tariq-mansour'],
            [
                'display_name_ar' => 'طارق منصور',
                'display_name_en' => 'Tariq Mansour',
                'specialty_ar'    => 'مصمم منتجات رقمية وتجربة مستخدم',
                'specialty_en'    => 'Senior Product & UI/UX Designer',
                'bio_ar'          => 'متخصص في بناء أنظمة التصميم وتطبيقات الويب والموبايل.',
                'bio_en'          => 'Specialized in scalable design systems and high-conversion digital products.',
                'city_ar'         => 'دبي',
                'city_en'         => 'Dubai',
                'avatar_path'     => '/assets/images/placeholder-artwork.svg',
                'is_verified'     => true,
                'is_active'       => true,
            ],
        );

        ContactChannel::query()->updateOrCreate(
            ['designer_id' => $noura->id, 'channel_type' => ContactChannel::TYPE_WHATSAPP, 'channel_value' => '966501112233'],
            ['is_primary' => true, 'is_active' => true],
        );
        ContactChannel::query()->updateOrCreate(
            ['designer_id' => $noura->id, 'channel_type' => ContactChannel::TYPE_EMAIL, 'channel_value' => 'noura@artlink.example'],
            ['is_primary' => false, 'is_active' => true],
        );
        ContactChannel::query()->updateOrCreate(
            ['designer_id' => $tariq->id, 'channel_type' => ContactChannel::TYPE_WHATSAPP, 'channel_value' => '971504445566'],
            ['is_primary' => true, 'is_active' => true],
        );
        ContactChannel::query()->updateOrCreate(
            ['designer_id' => $tariq->id, 'channel_type' => ContactChannel::TYPE_EMAIL, 'channel_value' => 'tariq@artlink.example'],
            ['is_primary' => false, 'is_active' => true],
        );

        Artwork::query()->updateOrCreate(
            ['slug' => 'qafilah-coffee-identity'],
            [
                'designer_id'      => $noura->id,
                'category_id'      => $catBrand->id,
                'title_ar'         => 'هوية محمصة قافلة المختصة',
                'title_en'         => 'Qafilah Specialty Roastery Identity',
                'summary_ar'       => 'نظام هوية بصرية يمزج الخط الكوفي بدرجات الكحلي والنحاسي.',
                'summary_en'       => 'Complete visual identity blending Kufic forms with deep navy and copper.',
                'description_ar'   => 'مشروع إعادة تصميم شاملة لعلامة محمصة قافلة يشمل الشعار ودليل الهوية والمطبوعات.',
                'description_en'   => 'Comprehensive brand identity overhaul covering logotype, guidelines, and print collateral.',
                'cover_image_path' => '/assets/images/placeholder-artwork.svg',
                'is_published'     => true,
                'is_featured'      => true,
            ],
        );

        Artwork::query()->updateOrCreate(
            ['slug' => 'mizan-fintech-app'],
            [
                'designer_id'      => $tariq->id,
                'category_id'      => $catUiUx->id,
                'title_ar'         => 'تطبيق ميزان للإدارة المالية',
                'title_en'         => 'Mizan Personal Finance App',
                'summary_ar'       => 'واجهة مستخدم ثنائية اللغة بتجربة لوحة تحكم ذكية.',
                'summary_en'       => 'Bilingual mobile interface with crisp RTL/LTR parity.',
                'description_ar'   => 'نظام تصميم مرن يدعم العربية والإنجليزية بالكامل وسريع الاستجابة.',
                'description_en'   => 'Flexible bilingual design system with full RTL/LTR parity and rapid financial workflows.',
                'cover_image_path' => '/assets/images/placeholder-artwork.svg',
                'is_published'     => true,
                'is_featured'      => true,
            ],
        );

        Artwork::query()->updateOrCreate(
            ['slug' => 'ward-botanical-packaging'],
            [
                'designer_id'      => $noura->id,
                'category_id'      => $catPackaging->id,
                'title_ar'         => 'تغليف مجموعة ورد للعناية الطبيعية',
                'title_en'         => 'Ward Botanical Skincare Packaging',
                'summary_ar'       => 'عبوات صديقة للبيئة بزخارف نباتية وألوان دافئة.',
                'summary_en'       => 'Eco-conscious cartons with hand-drawn botanical motifs.',
                'description_ar'   => 'مجموعة تغليف من 6 منتجات باستخدام ورق معاد تدويره وطباعة بارزة.',
                'description_en'   => 'Six-SKU skincare packaging line crafted with recycled stock and embossed details.',
                'cover_image_path' => '/assets/images/placeholder-artwork.svg',
                'is_published'     => true,
                'is_featured'      => false,
            ],
        );
    }
}
