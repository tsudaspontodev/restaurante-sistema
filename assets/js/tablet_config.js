// Painel de configuração oculto do Tablet. A mesa final é validada e vinculada no servidor.
(() => {
    const modal = document.getElementById('modalConfigurarMesa');
    const form = document.getElementById('formLoginTablet');
    if (!modal || !form) return;

    const endpoint = '../api/configurar_mesa_tablet.php';
    const erro = document.getElementById('erroConfigTablet');
    const credenciais = document.getElementById('etapaCredenciais');
    const etapaMesa = document.getElementById('etapaMesa');
    const botaoLogin = document.getElementById('btnLoginTablet');
    const botaoSalvar = document.getElementById('btnSalvarMesaTablet');
    const seletor = document.getElementById('tabletMesaSelect');
    let credencialValidada = null;

    const exibirErro = mensagem => {
        erro.textContent = mensagem;
        erro.classList.remove('d-none');
    };

    async function enviar(dados) {
        const resposta = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(dados),
        });
        const resultado = await resposta.json();
        if (!resposta.ok || !resultado.sucesso) {
            throw new Error(resultado.erro || 'Não foi possível concluir a configuração.');
        }
        return resultado;
    }

    function abrirPainel() {
        erro.classList.add('d-none');
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    const marca = document.getElementById('gatilhoConfiguracaoMesa');
    if (marca) {
        let inicioJanela = 0;
        let quantidadeToques = 0;
        marca.addEventListener('click', () => {
            const agora = Date.now();
            if (!inicioJanela || agora - inicioJanela > 3000) {
                inicioJanela = agora;
                quantidadeToques = 0;
            }
            quantidadeToques++;
            if (quantidadeToques >= 5) {
                inicioJanela = 0;
                quantidadeToques = 0;
                abrirPainel();
            }
        });
    }

    form.addEventListener('submit', async evento => {
        evento.preventDefault();
        erro.classList.add('d-none');
        const login = form.elements.login.value.trim();
        const senha = form.elements.senha.value;
        if (!login || !senha) return;

        botaoLogin.disabled = true;
        try {
            const resultado = await enviar({ acao: 'listar_mesas', login, senha });
            if (!resultado.mesas.length) throw new Error('Não há mesas ativas cadastradas.');
            credencialValidada = { login, senha };
            seletor.innerHTML = '<option value="">Selecione uma mesa</option>' + resultado.mesas.map(mesa => {
                const texto = String(mesa.numero).replace(/[&<>"']/g, caractere => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
                })[caractere]);
                return `<option value="${Number(mesa.id)}">Mesa ${texto}</option>`;
            }).join('');
            credenciais.classList.add('d-none');
            etapaMesa.classList.remove('d-none');
            botaoLogin.classList.add('d-none');
            botaoSalvar.classList.remove('d-none');
        } catch (falha) {
            exibirErro(falha.message);
        } finally {
            botaoLogin.disabled = false;
        }
    });

    botaoSalvar.addEventListener('click', async () => {
        erro.classList.add('d-none');
        if (!credencialValidada || !seletor.value) {
            exibirErro('Selecione uma mesa.');
            return;
        }
        botaoSalvar.disabled = true;
        try {
            await enviar({ ...credencialValidada, acao: 'configurar', mesa_id: Number(seletor.value) });
            window.location.reload();
        } catch (falha) {
            exibirErro(falha.message);
        } finally {
            botaoSalvar.disabled = false;
        }
    });

    const botaoReset = document.getElementById('btnDesvincularTablet');
    if (botaoReset) {
        botaoReset.addEventListener('click', async () => {
            if (!credencialValidada) {
                exibirErro('Valide novamente o funcionário antes de desvincular.');
                credenciais.classList.remove('d-none');
                etapaMesa.classList.add('d-none');
                botaoLogin.classList.remove('d-none');
                botaoSalvar.classList.add('d-none');
                return;
            }
            if (!window.confirm('Desvincular a mesa e resetar este tablet?')) return;
            try {
                await enviar({ ...credencialValidada, acao: 'desvincular' });
                window.location.reload();
            } catch (falha) {
                exibirErro(falha.message);
            }
        });
    }

    modal.addEventListener('hidden.bs.modal', () => {
        form.reset();
        credencialValidada = null;
        credenciais.classList.remove('d-none');
        etapaMesa.classList.add('d-none');
        botaoLogin.classList.remove('d-none');
        botaoSalvar.classList.add('d-none');
        erro.classList.add('d-none');
    });
})();
