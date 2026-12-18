<?php

namespace Pondol\Meta\Services;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Pondol\Meta\Models\Meta as mMeta;

class Meta
{
    public $id;

    public $title = '';

    public $keywords = '';

    public $description = '';

    public $path;

    public $created_at;

    public $updated_at;

    public $og;

    public $twitter;

    public $robots = 'index,follow';

    // 특정 검색엔진 봇 전용 robots 지시어 보관 배열
    public $botRobots = [];

    public $canonical = null;

    public $structuredData = [];

    private $structuredDataType = null; // 기본 @type을 Article로 설정

    private $faqItems = [];

    public $extras = [];

    public function __construct()
    {
        $this->og = new \stdClass;
        $this->og->type = 'article'; // 'website'
        $this->og->locale = 'ko_KR';
        $this->og->site_name = config('app.name', 'OnStory');
        $this->twitter = new \stdClass;
        $this->twitter->card = 'summary_large_image'; // summary
        $this->robots = config('pondol-meta.robots');
        $this->structuredData = [];
    }

    /**
     * 게시물 등록이나 수정시 사용
     */
    public function set($route_name, $route_params)
    {

        $meta = mMeta::firstOrCreate(['name' => $route_name, 'params' => json_encode($route_params)]);
        $this->id = $meta->id;
        $this->title = $this->sanitizeText($meta->title);
        $this->keywords = $this->sanitizeText($meta->keywords);
        $this->description = $this->sanitizeText($meta->description);

        $this->created_at = $meta->created_at;
        $this->updated_at = $meta->updated_at;
        $this->og->image = $meta->image ?: config('pondol-meta.defaults.image');

        if (! $meta->path && $route_name) {
            try {
                $meta->path = str_replace(config('app.url'), '', route($route_name, $route_params));

                $meta->save();
            } catch (\Exception $e) {
                \Log::debug($e->getMessage());
            }
        }

        $this->path = $meta->path;

        return $this;
    }

    public function get()
    {

        $route_name = Route::currentRouteName();
        // $type='route';
        if (! $route_name) {
            $route_name = request()->path();
            // $type='path';
        }

        $route_params = [];
        foreach (Route::getCurrentRoute()->parameterNames as $p) {
            $route_params[$p] = Route::getCurrentRoute()->originalParameter($p);
        }

        return $this->set($route_name, $route_params);
    }

    public function title($title)
    {
        if ($title) {
            $this->title = $this->sanitizeText($title);
        }

        return $this;
    }

    public function keywords($keywords)
    {
        if ($keywords) {
            $this->keywords = $this->sanitizeText($keywords);
        }

        return $this;
    }

    /**
     * robots 메타 태그의 content 값을 설정하는 메소드
     * $bot 파라미터가 주어지면 해당 봇 전용 태그로 설정됩니다.
     *
     * @param  string  $content  (예: 'noindex, follow', 'noindex, nofollow')
     * @param  string|null  $bot  봇 이름 (예: 'googlebot', 'bingbot', 'yeti' 등)
     * @return self
     */
    public function robots(string $content, ?string $bot = null)
    {
        if ($bot) {
            $this->botRobots[strtolower($bot)] = $content;
        } else {
            $this->robots = $content;
        }

        return $this;
    }

    /**
     * 구글봇(googlebot) 전용 robots 메타 설정 헬퍼
     *
     * @param  string  $content  기본값: 'noindex, follow'
     * @return self
     */
    public function googlebot(string $content = 'noindex, follow')
    {
        return $this->robots($content, 'googlebot');
    }

    /**
     * 빙봇(bingbot) 전용 robots 메타 설정 헬퍼
     */
    public function bingbot(string $content = 'noindex, follow')
    {
        return $this->robots($content, 'bingbot');
    }

    /**
     * 네이버봇(yeti) 전용 robots 메타 설정 헬퍼
     */
    public function yeti(string $content = 'index, follow')
    {
        return $this->robots($content, 'yeti');
    }

    /**
     * 구글 뉴스봇(googlebot-news) 전용 헬퍼
     */
    public function googlebotNews(string $content = 'noindex')
    {
        return $this->robots($content, 'googlebot-news');
    }

    /**
     * Canonical URL을 설정하는 메소드
     *
     * @param  string|null  $url  Canonical URL. null일 경우 자동 생성 시도.
     * @return self
     */
    public function canonical($url = null)
    {
        if ($url) {
            // URL이 직접 제공된 경우, 해당 URL을 사용
            $this->canonical = $url;
        } else {
            // URL이 제공되지 않은 경우, 현재 라우트의 파라미터 없이 URL을 생성 (기본값)
            try {
                $this->canonical = route(Route::currentRouteName());
            } catch (\Exception $e) {
                // 라우트 파라미터가 필수인 경우 오류가 발생할 수 있으므로 예외 처리
                $this->canonical = request()->url();
            }
        }

        $this->syncCanonicalToStructuredData();

        return $this;
    }

    /**
     * OpenGraph URL을 강제로 설정하는 메서드
     * 컨트롤러에서 ->ogUrl(...) 로 호출 가능
     */
    public function ogUrl($url)
    {
        $this->og->url = $url;

        return $this;
    }

    /**
     * JSON-LD의 @type을 설정하는 헬퍼 메소드
     */
    public function type(string $type)
    {
        $this->structuredDataType = $type;
        // 체이닝을 위해 structuredData()를 호출하기 전에 사용 가능
        // if (isset($this->structuredData['@type'])) {
        //     $this->structuredData['@type'] = $type;
        // }

        return $this;
    }

    /**
     * FAQ 항목을 추가하는 빌더 메소드
     *
     * @return self
     */
    public function faq(\Closure $callback)
    {
        $callback($this);

        return $this;
    }

    /**
     * faq() 콜백 내부에서 사용될 헬퍼 메소드
     */
    public function addFaq(string $question, string $answer)
    {
        $this->faqItems[] = [
            '@type' => 'Question',
            'name' => $question,
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text' => $answer,
            ],
        ];
    }

    /**
     * [신규/개선] 지능형 설명문 설정
     * 데이터가 있을 때만 해당 문구를 포함하여 설명을 구성합니다.
     * 예: $meta->smartDescription('기질 분석', $charms, '매력 포인트(:data)');
     */
    public function smartDescription(string $base, array $data = [], string $template = '', string $suffix = '')
    {
        $result = $base;

        if (! empty($data)) {
            $dataString = implode(', ', array_slice($data, 0, 3));
            if ($template && str_contains($template, ':data')) {
                $result .= ' '.str_replace(':data', $dataString, $template);
            } else {
                $result .= ' '.$dataString;
            }
        }

        if ($suffix) {
            $result .= ' '.$suffix;
        }

        $this->description = $this->sanitizeText($result);

        return $this;
    }

    /**
     * JSON-LD 구조화된 데이터를 설정합니다.
     * 파라미터 없이 호출하면, 기존 meta 정보와 type()으로 설정된 타입을 기반으로 JSON-LD를 자동 생성합니다.
     * 파라미터로 배열을 전달하면, 해당 데이터를 기존 structuredData에 병합합니다.
     *
     * @param  array|null  $data  Schema.org 규격에 맞는 PHP 배열 또는 null
     * @return self
     */
    public function structuredData(?array $data = null)
    {
        // 1. 현재 저장된 데이터 가져오기
        $currentSchema = (array) $this->structuredData;

        // 2. 외부 데이터($data)가 들어왔을 때 병합 로직
        if ($data) {
            // [CASE 1] 외부 데이터가 '다중 스키마(배열 리스트)'인 경우 (예: [Schema A, Schema B])
            if (isset($data[0])) {
                if (! empty($currentSchema)) {
                    // 기존 데이터가 단일 객체라면 리스트로 감쌈
                    $currentList = isset($currentSchema[0]) ? $currentSchema : [$currentSchema];
                    $currentSchema = array_merge($currentList, $data);
                } else {
                    $currentSchema = $data;
                }
            }
            // [CASE 2] 외부 데이터가 '단일 스키마'인 경우
            else {
                // 기존 데이터가 비어있으면 그대로 할당
                if (empty($currentSchema)) {
                    $currentSchema = $data;
                }
                // 기존 데이터가 '다중 스키마(리스트)'라면 배열 끝에 추가
                elseif (isset($currentSchema[0])) {
                    $currentSchema[] = $data;
                }
                // [CASE 3] 기존 데이터도 단일, 외부 데이터도 단일 -> 지능형 병합 (Smart Merge)
                else {
                    $currentType = $currentSchema['@type'] ?? $this->structuredDataType;
                    $incomingType = $data['@type'] ?? null;

                    // (3-1) 기존이 Product이고, 들어온 것이 다른 타입(Quiz 등)이라면 -> mainEntity로 감싸기
                    if ($currentType === 'Product' && $incomingType && $incomingType !== 'Product') {
                        // 이미지 필드는 안전하게 병합 (Product에도 이미지가 있으면 좋음)
                        if (isset($data['image'])) {
                            $this->mergeImage($currentSchema, $data['image']);
                            unset($data['image']);
                        }

                        // 나머지는 mainEntity로 병합
                        if (isset($currentSchema['mainEntity'])) {
                            // 이미 mainEntity가 있다면 배열로 변환해서 추가
                            $existingMain = isset($currentSchema['mainEntity'][0]) ? $currentSchema['mainEntity'] : [$currentSchema['mainEntity']];
                            $existingMain[] = $data;
                            $currentSchema['mainEntity'] = $existingMain;
                        } else {
                            $currentSchema['mainEntity'] = $data;
                        }
                    }
                    // (3-2) 서로 다른 독립적인 타입이라면 (예: CollectionPage + FAQPage) -> 리스트(@graph)로 변환
                    elseif ($currentType && $incomingType && $currentType !== $incomingType) {
                        $currentSchema = [$currentSchema, $data];
                    }
                    // (3-3) 같은 타입이거나 단순 속성 추가 -> 일반 병합
                    else {
                        if (isset($data['image'])) {
                            $this->mergeImage($currentSchema, $data['image']);
                            unset($data['image']);
                        }
                        $currentSchema = array_merge($currentSchema, $data);
                    }
                }
            }
        }

        // 3. 자동 스키마(기본값) 생성 (기존 데이터가 하나도 없을 때만 적용)
        // 기존 코드의 switch 문 로직을 그대로 유지
        if (empty($currentSchema) && $this->structuredDataType) {
            $autoSchema = [
                '@context' => 'https://schema.org',
                '@type' => $this->structuredDataType,
                'name' => $this->title,
                'description' => $this->description,
                'url' => url()->current(),
            ];

            switch ($this->structuredDataType) {
                case 'Article':
                    $autoSchema['headline'] = $this->title;
                    $autoSchema['image'] = $this->og->image ? url($this->og->image) : null;
                    $autoSchema['author'] = config('pondol-meta.structured_data.author');
                    $autoSchema['publisher'] = config('pondol-meta.structured_data.publisher');
                    $autoSchema['datePublished'] = $this->created_at ? $this->created_at->toIso8601String() : null;
                    $autoSchema['dateModified'] = $this->updated_at ? $this->updated_at->toIso8601String() : null;
                    break;
                case 'Service':
                    $autoSchema['provider'] = config('pondol-meta.structured_data.publisher');
                    $autoSchema['image'] = $this->og->image ? url($this->og->image) : null;
                    break;
                case 'WebPage':
                    $autoSchema['publisher'] = config('pondol-meta.structured_data.publisher');
                    break;
                case 'FAQPage':
                    if (! empty($this->faqItems)) {
                        $autoSchema['mainEntity'] = $this->faqItems;
                    }
                    break;
            }

            // FAQItems가 있는데 타입이 FAQPage가 아니라면 mainEntity에 추가
            if (! empty($this->faqItems) && $this->structuredDataType !== 'FAQPage') {
                $autoSchema['mainEntity'] = $this->faqItems;
            }

            $currentSchema = $autoSchema;
        }

        // 4. [이미지 자동 주입] 스키마에 이미지가 없고 OG 이미지가 있다면 주입 (단일 객체일 때만)
        // 리스트(@graph)인 경우 첫 번째 요소에 주입
        if (! empty($this->og->image)) {
            $targetImage = url($this->og->image);

            // [CASE A] @graph 키를 가진 연관 배열인 경우 -> @graph의 첫 번째 요소에 주입
            if (isset($currentSchema['@graph'][0])) {
                if (! isset($currentSchema['@graph'][0]['image'])) {
                    $currentSchema['@graph'][0]['image'] = [$targetImage];
                }
            }
            // [CASE B] 순수 숫자 인덱스 다중 스키마([0 => ..., 1 => ...])인 경우
            elseif (isset($currentSchema[0])) {
                if (! isset($currentSchema[0]['image'])) {
                    $currentSchema[0]['image'] = [$targetImage];
                }
            }
            // [CASE C] 일반 단일 객체인 경우 (Product, Article 등)
            else {
                if (! isset($currentSchema['image'])) {
                    $currentSchema['image'] = [$targetImage];
                }
            }
        }

        // 5. 최종 반환 형태 결정 (@graph 자동 변환)
        // 숫자로 된 키(0, 1...)가 존재하면 다중 스키마이므로 @graph로 감싼다.
        if (isset($currentSchema[0])) {
            $this->structuredData = [
                '@context' => 'https://schema.org',
                '@graph' => $currentSchema,
            ];
        } else {
            // 단일 스키마라면 @context를 포함하여 저장
            // 이미 @context가 있다면 덮어씌우지 않음
            if (! isset($currentSchema['@context'])) {
                $currentSchema = array_merge(['@context' => 'https://schema.org'], $currentSchema);
            }
            $this->structuredData = $currentSchema;
        }

        // null 값 필터링 및 정규화
        $this->normalizeStructuredData();
        $this->syncCanonicalToStructuredData();

        return $this;
    }

    // 2차 배열용
    public function extractKeywordsFromArray($arr, $key)
    {
        $keywords = [];
        foreach ($arr as $val) {
            foreach ($val as $k => $v) {
                if ($k == $key) {
                    array_push($keywords, $v);
                }
            }
        }
        $this->keywords = $this->sanitizeText(implode(',', $keywords));

        return $this;
    }

    public function description($description)
    {
        if ($description) {
            $this->description = $this->sanitizeText($description);
        }

        return $this;
    }

    public function image($path)
    {
        if ($path) {
            $fullUrl = (str_starts_with($path, 'http')) ? $path : url($path);
            $this->og->image = $fullUrl;
            $this->twitter->image = $fullUrl;

            // [추가] 이미 structuredData가 생성되어 있다면 해당 이미지도 즉시 변경
            if (! empty($this->structuredData)) {
                if (isset($this->structuredData['@graph'][0])) {
                    $this->structuredData['@graph'][0]['image'] = [$fullUrl];
                } elseif (isset($this->structuredData['image'])) {
                    $this->structuredData['image'] = [$fullUrl];
                }
            }
        }

        return $this;
    }

    /** @deprecated */
    public function path($path)
    {
        $this->path = $path ?? $this->path;

        return $this;
    }

    /** @deprecated */
    public function setTitle($title)
    {
        $this->title = $title;
        // $this->ogImage($title);
    }

    public function suffix($callback)
    {
        $c_suffix = new Suffix($this);
        $callback($c_suffix);

        return $this;
    }

    public function create_image($callback)
    {
        $c_img = new Image($this);
        $callback($c_img);

        return $this;
    }

    public function update()
    {
        mMeta::where('id', $this->id)->update([
            'title' => $this->title,
            'keywords' => $this->keywords,
            'description' => $this->description,
            'image' => $this->og->image,
            'path' => $this->path,
        ]);
    }

    public function getTitle()
    {
        return $this->title;
    }

    public function getDescription()
    {
        return $this->description;
    }

    // 2. 임의의 태그를 추가하는 메서드 (체이닝 지원)
    public function tag($name, $content)
    {
        $this->extras[$name] = $content;

        return $this;
    }

    public function toArray()
    {

        // 뷰 렌더링 직전 canonical과 structuredData 최종 동기화
        $this->syncCanonicalToStructuredData();

        // og:url이 별도로 설정되지 않았다면, 현재 페이지의 Full URL(파라미터 포함)을 기본값으로 설정
        if (! isset($this->og->url)) {
            $this->og->url = request()->fullUrl();
        }

        $meta = [];
        $og = [];
        $twitter = [];

        foreach ($this as $key => $value) {
            if (is_array($value) || is_object($value)) {
                if ($key === 'og') {
                    foreach ($value as $og_key => $og_value) {
                        // 이미지 경로 처리 로직 강화
                        if ($og_key === 'image' && $og_value) {
                            // 1. 절대 경로(http...)가 아닌 경우에만 도메인 붙이기
                            if (! str_starts_with($og_value, 'http://') && ! str_starts_with($og_value, 'https://')) {

                                // 2. [핵심] 도메인 끝의 슬래시 제거 + 경로 앞의 슬래시 추가 보장
                                $baseUrl = rtrim(config('app.url'), '/'); // 도메인 뒤 '/' 제거
                                $path = Str::start($og_value, '/'); // 경로 앞 '/' 강제 추가

                                $og_value = $baseUrl.$path;
                            }

                            $og[$og_key] = $og_value;

                            // 트위터 이미지도 동기화
                            $twitter['image'] = $og_value;
                        } else {
                            $og[$og_key] = $og_value;
                        }
                    }
                } elseif ($key === 'twitter') {
                    foreach ($value as $tw_key => $tw_value) {
                        $twitter[$tw_key] = $tw_value;
                    }
                }

                continue;
            }

            switch ($key) {
                case 'id':
                case 'path':
                case 'created_at':
                case 'updated_at':
                case 'canonical':
                case 'structuredDataType':
                    break;
                case 'description':
                    $meta[$key] = $value;
                    $og[$key] = $value;
                    $twitter[$key] = $value;
                    break;
                case 'title':
                    $og[$key] = $value;
                    $twitter[$key] = $value;
                    break;
                default:
                    $meta[$key] = $value;
                    break;
            }
        }

        // 봇별 robots 지시어를 meta 태그 목록에 병합
        foreach ($this->botRobots as $bot => $content) {
            $meta[$bot] = $content;
        }

        // 임의 태그 병합 (기존 코드)
        foreach ($this->extras as $name => $content) {
            $meta[$name] = $content;
        }

        return [$meta, $og, $twitter];
    }

    /**
     * Product 스키마를 생성하고 설정합니다.
     *
     * @param  array  $productData  ['sku' => ..., 'price' => ...]
     * @return self
     */
    public function buildProductSchema(array $productData = [])
    {
        $this->type('Product'); // 타입을 'Product'로 설정 (이것은 $this->structuredDataType에 저장됨)
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product', // 여기서 Product를 명시
            'name' => $this->title,
            'description' => $this->description,
            'image' => $this->og->image ? url($this->og->image) : null,
            'sku' => $productData['sku'] ?? null,
            'brand' => ['@type' => 'Brand', 'name' => config('app.name', '길라잡이')],
            'offers' => [
                '@type' => 'Offer', 'url' => url()->current(), 'priceCurrency' => 'KRW',
                'price' => $productData['price'] ?? '0', 'availability' => 'https://schema.org/InStock',
                'seller' => ['@type' => 'Organization', 'name' => config('app.name', '길라잡이')],
            ],
        ];
        // buildProductSchema는 자체적으로 structuredData를 생성하므로,
        // 여기에 바로 병합해주는 것이 맞습니다.
        $this->structuredData = array_merge($this->structuredData, $schema);

        return $this;
    }

    /**
     * Article 스키마를 생성하고 설정합니다.
     *
     * @return self
     */
    public function buildArticleSchema()
    {
        $this->type('Article');
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $this->title,
            'description' => $this->description,
            'image' => $this->og->image ? [url($this->og->image)] : null,
            'author' => config('pondol-meta.structured_data.author'),
            'publisher' => config('pondol-meta.structured_data.publisher'),
            'datePublished' => $this->created_at ? $this->created_at->toIso8601String() : now()->subWeek()->toIso8601String(),
            'dateModified' => $this->updated_at ? $this->updated_at->toIso8601String() : now()->toIso8601String(),
        ];
        // buildArticleSchema는 자체적으로 structuredData를 생성하므로,
        // 여기에 바로 병합해주는 것이 맞습니다.
        $this->structuredData = array_merge($this->structuredData, $schema);

        return $this;
    }

    /**
     * CollectionPage 스키마를 생성하고 설정합니다.
     * 페이지에 포함된 링크들의 목록을 받아서 'hasPart' 속성을 자동으로 구성합니다.
     *
     * @param  array  $items  ['name' => '항목 이름', 'url' => '항목 URL'] 형태의 배열
     * @return self
     */
    public function buildCollectionPageSchema(array $items = [])
    {
        $this->type('CollectionPage');
        $hasPart = [];
        foreach ($items as $item) {
            if (isset($item['name']) && isset($item['url'])) {
                $hasPart[] = ['@type' => 'WebPage', 'name' => $item['name'], 'url' => $item['url']];
            }
        }
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $this->title,
            'description' => $this->description,
            'hasPart' => $hasPart,
        ];
        // buildCollectionPageSchema는 자체적으로 structuredData를 생성하므로,
        // 여기에 바로 병합해주는 것이 맞습니다.
        $this->structuredData = array_merge($this->structuredData, $schema);

        return $this;
    }

    /**
     * FAQPage 스키마를 생성하고 설정합니다.
     * 이 메소드는 이전에 만들었던 faq() 빌더와 함께 작동합니다.
     *
     * @return self
     */
    public function buildFaqPageSchema()
    {
        $this->type('FAQPage');
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $this->faqItems,
        ];
        // buildFaqPageSchema는 자체적으로 structuredData를 생성하므로,
        // 여기에 바로 병합해주는 것이 맞습니다.
        $this->structuredData = array_merge($this->structuredData, $schema);

        return $this;
    }

    public function applySchema(?array $data = null)
    {
        // 파라미터로 받은 데이터($data)가 있으면, 기존 데이터와 병합합니다.
        if ($data) {
            if (isset($data[0])) {
                $this->structuredData = $data;
            } else {
                $this->structuredData = array_merge($this->structuredData, $data);
            }
        }

        // 만약 아무런 structuredData가 설정되지 않았다면, 기본 스키마를 생성합니다.
        if (empty($this->structuredData)) {
            $this->buildDefaultSchema();
        }

        return $this;
    }

    /**
     * structuredData가 비어있을 때 호출될 기본 스키마 생성 헬퍼
     */
    private function buildDefaultSchema()
    {
        $this->type($this->structuredDataType ?? 'WebPage'); // 기본값이 없으면 WebPage

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $this->structuredDataType,
            'name' => $this->title,
            'description' => $this->description,
            'publisher' => config('pondol-meta.structured_data.publisher'),
        ];
        $this->structuredData = $schema;
    }

    /**
     * structuredData 내부의 값들을 최종적으로 정규화하는 헬퍼
     */
    private function normalizeStructuredData()
    {
        if (empty($this->structuredData)) {
            return;
        }

        $reviewableTypes = [
            'Product', 'SoftwareApplication', 'Book', 'Course',
            'Event', 'HowTo', 'LocalBusiness', 'Recipe', 'CreativeWork',
        ];

        $currentType = $this->structuredDataType ?? 'WebPage';

        // [추가] 1. @graph 연관 배열 형태인 경우: ['@context' => ..., '@graph' => [...]]
        if (isset($this->structuredData['@graph']) && is_array($this->structuredData['@graph'])) {
            foreach ($this->structuredData['@graph'] as $key => $schema) {
                $this->structuredData['@graph'][$key] = $this->filterAggregateRating($schema, $reviewableTypes);
                $this->structuredData['@graph'][$key] = $this->normalizeSchema($this->structuredData['@graph'][$key]);
            }
        }
        // 2. 순수 다중 배열 형태인 경우: [0 => ..., 1 => ...]
        elseif (isset($this->structuredData[0]) && is_array($this->structuredData[0])) {
            foreach ($this->structuredData as $key => $schema) {
                $this->structuredData[$key] = $this->filterAggregateRating($schema, $reviewableTypes);
                $this->structuredData[$key] = $this->normalizeSchema($this->structuredData[$key]);
            }
        }
        // 3. 단일 형태인 경우
        else {
            $schemaType = $this->structuredData['@type'] ?? $currentType;
            if (! in_array($schemaType, $reviewableTypes)) {
                unset($this->structuredData['aggregateRating']);
            }
            $this->structuredData = $this->normalizeSchema($this->structuredData);
        }
    }

    /**
     * 단일 스키마 객체를 정규화하는 헬퍼
     */
    private function normalizeSchema(array $schema): array
    {
        if (isset($schema['publisher']['logo']['url']) && ! Str::startsWith($schema['publisher']['logo']['url'], 'http')) {
            $schema['publisher']['logo']['url'] = url($schema['publisher']['logo']['url']);
        }
        if (isset($schema['provider']['logo']['url']) && ! Str::startsWith($schema['provider']['logo']['url'], 'http')) {
            $schema['provider']['logo']['url'] = url($schema['provider']['logo']['url']);
        }
        if (isset($schema['image'])) {
            if (is_array($schema['image'])) {
                foreach ($schema['image'] as $key => $url) {
                    if (! Str::startsWith($url, 'http')) {
                        $schema['image'][$key] = url($url);
                    }
                }
            } elseif (is_string($schema['image']) && ! Str::startsWith($schema['image'], 'http')) {
                $schema['image'] = url($schema['image']);
            }
        }

        // null 값을 가진 키를 제거
        return array_filter($schema, fn ($value) => ! is_null($value));
    }

    // 이미지 병합 헬퍼
    private function mergeImage(array &$schema, $newImage)
    {
        if (! isset($schema['image'])) {
            $schema['image'] = $newImage;

            return;
        }
        $existing = is_array($schema['image']) ? $schema['image'] : [$schema['image']];
        $new = is_array($newImage) ? $newImage : [$newImage];
        $schema['image'] = array_values(array_unique(array_merge($existing, $new)));
    }

    /**
     * 스키마 내부의 평점 필터링 헬퍼
     * 타입이 허용 목록에 없으면 aggregateRating을 제거합니다.
     */
    private function filterAggregateRating(array $schema, array $allowedTypes)
    {
        // 스키마에 평점이 있고, 타입(@type)이 존재할 때 검사
        if (isset($schema['aggregateRating']) && isset($schema['@type'])) {
            // 허용된 타입이 아니라면 과감히 삭제
            if (! in_array($schema['@type'], $allowedTypes)) {
                unset($schema['aggregateRating']);
            }
        }

        return $schema;
    }

    /**
     * 메타 태그(title, description, keywords)용 순수 텍스트 정제
     */
    private function sanitizeText(?string $text): string
    {
        if (empty($text)) {
            return '';
        }

        // 1. HTML 엔티티 디코딩 (&lt;p&gt; -> <p>, &nbsp; -> 공백 등)
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // 2. 줄바꿈/블록 태그가 붙어있는 경우 단어가 이어지지 않도록 공백 삽입 후 태그 제거
        $text = preg_replace('/<(br|p|div|li|h[1-6]|tr)[^>]*>/i', ' ', $text);
        $text = strip_tags($text);

        // 3. non-breaking space(&nbsp;) 및 연속 공백/줄바꿈 정리
        $text = str_replace("\xC2\xA0", ' ', $text);

        return Str::squish($text);
    }

    /**
     * 설정된 canonical URL이 있다면 Product 스키마의 offers.url을 동기화합니다.
     */
    private function syncCanonicalToStructuredData(): void
    {
        if (! $this->canonical || empty($this->structuredData)) {
            return;
        }

        $this->applyCanonicalToSchema($this->structuredData);
    }

    /**
     * 단일 스키마, 다중 배열, @graph 구조를 모두 대응하여 offers.url을 canonical로 교체합니다.
     */
    private function applyCanonicalToSchema(array &$schema): void
    {
        // 1. @graph 구조인 경우
        if (isset($schema['@graph']) && is_array($schema['@graph'])) {
            foreach ($schema['@graph'] as &$item) {
                if (is_array($item)) {
                    $this->applyCanonicalToSchema($item);
                }
            }

            return;
        }

        // 2. 순수 숫자 인덱스 다중 배열인 경우
        if (isset($schema[0]) && is_array($schema[0])) {
            foreach ($schema as &$item) {
                if (is_array($item)) {
                    $this->applyCanonicalToSchema($item);
                }
            }

            return;
        }

        // 3. Product 스키마의 offers.url 교체
        if (($schema['@type'] ?? null) === 'Product' && isset($schema['offers'])) {
            if (isset($schema['offers'][0]) && is_array($schema['offers'][0])) {
                foreach ($schema['offers'] as &$offer) {
                    if (is_array($offer)) {
                        $offer['url'] = $this->canonical;
                    }
                }
            } elseif (is_array($schema['offers'])) {
                $schema['offers']['url'] = $this->canonical;
            }
        }
    }
}
