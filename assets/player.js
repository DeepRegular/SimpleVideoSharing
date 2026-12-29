document.addEventListener('DOMContentLoaded', () => {

    // Plyr本体が読み込まれているかチェック
    if (typeof Plyr === 'undefined') {
        console.error('[Plyr] not loaded');
        return;
    }

    // video要素取得
    const video = document.getElementById('player');

    if (!video) {
        console.error('[Plyr] video element not found');
        return;
    }

    // 動画ごとに保存キーを分離（URLベース、#以降は含めない）
    const videoKey = location.href.split('#')[0];
    const storageKey = `video-progress:${videoKey}`;

    try {

        // Plyr初期化
        new Plyr(video, {

            iconUrl: 'assets/plyr/plyr.svg',

            controls: [
                'play-large',
                'play',
                'progress',
                'current-time',
                'mute',
                'volume',
                'settings',
                'fullscreen'
            ],

            settings: ['speed'],

            ratio: '16:9',

            invertTime: false,
            toggleInvert: true,
            resetOnEnd: false
        });

        // -----------------------------
        // 保存領域（使えない環境では何もしない）
        // -----------------------------
        const load = () => {
            try {
                return parseFloat(localStorage.getItem(storageKey));
            } catch (e) {
                return NaN;
            }
        };

        const store = (time) => {
            try {
                if (time === null) {
                    localStorage.removeItem(storageKey);
                } else {
                    localStorage.setItem(storageKey, String(time));
                }
            } catch (e) {
                // ストレージ制限時は無視
            }
        };

        // -----------------------------
        // 再生位置の復元
        // -----------------------------

        // 復元が済むまでは保存しない（前回の位置を0で上書きしないため）
        let restored = false;

        const restore = () => {

            if (restored) return;

            restored = true;

            const time = load();

            if (time > 0 && time < video.duration) {
                video.currentTime = time;
            }
        };

        // すでに読み込み済みならイベントはもう来ない
        if (video.readyState >= HTMLMediaElement.HAVE_METADATA) {
            restore();
        } else {
            video.addEventListener('loadedmetadata', restore);
        }

        // -----------------------------
        // 再生位置の保存（間引きあり）
        // -----------------------------
        let lastSavedTime = 0;
        let lastSavedAt = 0;

        const save = () => {

            // 最後まで見た動画は次回先頭から
            if (!restored || video.ended) return;

            lastSavedTime = video.currentTime;
            lastSavedAt = Date.now();

            store(lastSavedTime);
        };

        video.addEventListener('timeupdate', () => {

            // 2秒以上経っていないならスキップ
            if (Date.now() - lastSavedAt < 2000) return;

            // ほぼ変化してないなら保存しない
            if (Math.abs(video.currentTime - lastSavedTime) < 2) return;

            save();
        });

        // -----------------------------
        // 終了時：削除（任意）
        // -----------------------------
        video.addEventListener('ended', () => store(null));

        // -----------------------------
        // ページ離脱時も念のため保存
        // （スマホでは beforeunload が来ないことがある）
        // -----------------------------
        window.addEventListener('pagehide', save);

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') save();
        });

    } catch (e) {
        console.error('[Plyr] init failed', e);
    }

});
