<!DOCTYPE html>
<html lang="my">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>မြန်မာ့လက်ရာ - Premium Shop</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- TensorFlow.js Library for AI without API Key -->
    <script src="https://cdn.jsdelivr.net/npm/@tensorflow/tfjs"></script>
    <script src="https://cdn.jsdelivr.net/npm/@tensorflow-models/mobilenet"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Pyidaungsu:wght@400;700&display=swap');
        body { font-family: 'Pyidaungsu', sans-serif; background-color: #f8fafc; }
        .glass-nav { background: rgba(6, 78, 59, 0.95); backdrop-filter: blur(15px); }
        .section-content { display: none; }
        .section-content.active { display: block; }
    </style>
</head>
<body class="text-slate-900">

    <!-- NAVIGATION -->
    <nav class="glass-nav text-white p-4 sticky top-0 z-[60] shadow-xl">
        <div class="container mx-auto flex justify-between items-center px-4">
            <div class="flex items-center gap-3 cursor-pointer" onclick="showSection('home')">
                <i class="fas fa-leaf text-amber-400 text-2xl"></i>
                <h1 class="text-xl font-bold">မြန်မာ့လက်ရာ</h1>
            </div>
            <div class="flex gap-4 text-xs font-bold">
                <button onclick="showSection('home')" class="hover:text-amber-400">ပင်မ</button>
                <button onclick="showSection('ai-scanner')" class="hover:text-amber-400">AI စကင်နာ</button>
                <button onclick="toggleCart()" class="relative bg-white/10 p-2 rounded-xl">
                    <i class="fas fa-shopping-cart"></i>
                    <span id="cart-count" class="absolute -top-1 -right-1 bg-red-500 text-[10px] w-4 h-4 rounded-full flex items-center justify-center">0</span>
                </button>
            </div>
        </div>
    </nav>

    <main class="container mx-auto px-4 py-10 min-h-screen">
        
        <!-- HOME SECTION -->
        <section id="home" class="section-content active">
            <h2 class="text-2xl font-bold text-emerald-900 mb-8">ရရှိနိုင်သော ပစ္စည်းများ</h2>
            <div id="product-grid" class="grid grid-cols-2 md:grid-cols-4 gap-6">
                <!-- Products will be injected here -->
            </div>
        </section>

        <!-- AI SCANNER SECTION (NO API KEY NEEDED) -->
        <section id="ai-scanner" class="section-content">
            <div class="max-w-2xl mx-auto bg-white p-10 rounded-[3rem] shadow-xl border border-emerald-50">
                <div class="text-center mb-8">
                    <div class="inline-block p-4 bg-emerald-100 rounded-full mb-4">
                        <i class="fas fa- brain text-4xl text-emerald-600"></i>
                    </div>
                    <h2 class="text-2xl font-bold text-emerald-900">Offline AI Scanner</h2>
                    <p class="text-slate-400 text-xs mt-2">API Key မလိုဘဲ Device ပေါ်တွင်တိုက်ရိုက်စစ်ဆေးပေးပါသည်</p>
                </div>

                <div class="border-4 border-dashed border-emerald-50 rounded-3xl p-10 text-center cursor-pointer hover:bg-emerald-50/30 transition-all" onclick="document.getElementById('ai-upload').click()">
                    <input type="file" id="ai-upload" class="hidden" accept="image/*" onchange="previewAndIdentify(this)">
                    <div id="upload-ui">
                        <i class="fas fa-camera text-4xl text-emerald-200 mb-4"></i>
                        <p class="text-sm font-bold text-slate-400">ဓာတ်ပုံရွေးရန် နှိပ်ပါ</p>
                    </div>
                    <img id="ai-preview" class="hidden w-full max-h-80 object-contain rounded-2xl shadow-md">
                </div>

                <div id="ai-loading" class="hidden mt-6 text-center">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-emerald-500 border-t-transparent"></div>
                    <p class="text-xs mt-2 font-bold text-emerald-600">AI စဉ်းစားနေပါသည်...</p>
                </div>

                <div id="ai-result" class="mt-6 p-6 bg-emerald-900 text-white rounded-3xl text-sm hidden">
                    <h4 class="font-bold border-b border-white/20 pb-2 mb-3">AI တွေ့ရှိချက် -</h4>
                    <ul id="prediction-list" class="space-y-2"></ul>
                </div>
            </div>
        </section>
    </main>

    <!-- CART MODAL (SIMPLIFIED) -->
    <div id="cartModal" class="fixed inset-0 bg-black/50 hidden z-[100] flex justify-end">
        <div class="bg-white w-80 h-full p-6 shadow-xl">
            <h2 class="text-xl font-bold mb-4">ခြင်းတောင်း</h2>
            <div id="cart-list" class="space-y-2"></div>
            <button onclick="toggleCart()" class="mt-4 w-full bg-slate-200 py-2 rounded-lg">ပိတ်မည်</button>
        </div>
    </div>

    <script>
        // Sample Data (In reality, fetch from your PHP/DB)
        const products = [
            {id: 1, name: "မြန်မာ့ရိုးရာ လက်ဖက်သုပ်", price: 3500, img: "https://images.unsplash.com/photo-1590005354167-6da97870c757?auto=format&fit=crop&q=80&w=400"},
            {id: 2, name: "လက်လုပ် ယွန်းထည်", price: 15000, img: "https://images.unsplash.com/photo-1582555172866-f73bb12a2ab3?auto=format&fit=crop&q=80&w=400"}
        ];

        let model = null;

        // Initialize TensorFlow MobileNet Model
        async function loadAIModel() {
            if (!model) {
                console.log("Loading AI Model...");
                model = await mobilenet.load();
                console.log("Model Loaded Successfully");
            }
        }

        function showSection(id) {
            document.querySelectorAll('.section-content').forEach(s => s.classList.remove('active'));
            document.getElementById(id).classList.add('active');
            if(id === 'ai-scanner') loadAIModel();
        }

        function toggleCart() { document.getElementById('cartModal').classList.toggle('hidden'); }

        // AI Identification without API
        async function previewAndIdentify(input) {
            if (!input.files || !input.files[0]) return;

            const reader = new FileReader();
            reader.onload = async (e) => {
                const imgElement = document.getElementById('ai-preview');
                const uploadUI = document.getElementById('upload-ui');
                const loading = document.getElementById('ai-loading');
                const resultDiv = document.getElementById('ai-result');
                const list = document.getElementById('prediction-list');

                imgElement.src = e.target.result;
                imgElement.classList.remove('hidden');
                uploadUI.classList.add('hidden');
                
                loading.classList.remove('hidden');
                resultDiv.classList.add('hidden');

                // Wait for image to load
                imgElement.onload = async () => {
                    if (!model) await loadAIModel();
                    
                    // Predict using TensorFlow.js
                    const predictions = await model.classify(imgElement);
                    
                    loading.classList.add('hidden');
                    resultDiv.classList.remove('hidden');
                    
                    list.innerHTML = predictions.map(p => `
                        <li class="flex justify-between items-center">
                            <span class="capitalize">${translateToBurmese(p.className)}</span>
                            <span class="bg-emerald-700 px-2 py-0.5 rounded text-[10px]">${(p.probability * 100).toFixed(1)}%</span>
                        </li>
                    `).join('');
                };
            };
            reader.readAsDataURL(input.files[0]);
        }

        // Simple Translation Helper for Common Items
        function translateToBurmese(label) {
            const dictionary = {
                'plate': 'ပန်းကန်',
                'cup': 'ခွက်',
                'food': 'အစားအစာ',
                'vase': 'ပန်းအိုး',
                'pottery': 'အိုးလုပ်ငန်း',
                'weaving': 'ရက်ကန်း',
                'clothing': 'အဝတ်အထည်'
            };
            const firstWord = label.split(',')[0].toLowerCase();
            return dictionary[firstWord] || firstWord + " (အင်္ဂလိပ်အမည်)";
        }

        // Render Products
        function renderProducts() {
            const grid = document.getElementById('product-grid');
            grid.innerHTML = products.map(p => `
                <div class="bg-white rounded-3xl overflow-hidden shadow-sm border p-4">
                    <img src="${p.img}" class="w-full aspect-square object-cover rounded-2xl mb-4">
                    <h3 class="font-bold text-sm truncate">${p.name}</h3>
                    <p class="text-emerald-700 font-bold mt-2">${p.price.toLocaleString()} Ks</p>
                    <button class="w-full mt-3 bg-slate-900 text-white py-2 rounded-xl text-xs hover:bg-emerald-600">ခြင်းထဲထည့်မည်</button>
                </div>
            `).join('');
        }

        window.onload = renderProducts;
    </script>
</body>
</html>