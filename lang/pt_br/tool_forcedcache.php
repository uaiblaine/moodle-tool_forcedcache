<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Language strings (Brazilian Portuguese).
 *
 * @package    tool_forcedcache
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['checkforcedcache'] = 'Verifica se o cache forçado está ativado.';
$string['config_array_parse_fail'] = 'Erro ao interpretar o array de configuração. A sintaxe do array pode estar malformada.';
$string['config_invalid'] = 'A configuração de cache é inválida em {$a}. Confira os armazenamentos, as regras e as sobreposições de definições com o README.';
$string['config_json_missing'] = 'Erro ao ler o arquivo JSON. O arquivo pode não existir, o caminho pode estar incorreto ou não ter sido definido.';
$string['config_json_parse_fail'] = 'Erro ao converter o JSON em array. A sintaxe do JSON pode estar malformada.';
$string['config_json_path_invalid'] = 'Caminho de configuração inválido: o arquivo JSON deve ficar fora do diretório de código do Moodle ($CFG->dirroot), que o servidor web pode servir. Consulte https://github.com/uaiblaine/moodle-tool_forcedcache#set-a-path-to-the-json-configuration para mais instruções.';
$string['config_path_and_array'] = 'Foram encontrados um caminho de arquivo e um array de configuração. Apenas um deles pode ser informado.';
$string['definition_name'] = 'Definição';
$string['definition_not_found'] = 'Definição não encontrada para a sobreposição de configuração: {$a}.';
$string['definition_override_not_allowed'] = 'Uma sobreposição da definição {$a->definition} altera uma propriedade que não pode ser sobreposta, ou lhe dá um valor do tipo errado. As sobreposições só podem alterar: {$a->allowed}.';
$string['definition_overrides'] = 'Sobreposições';
$string['definition_overrides_title'] = 'Sobreposições de definições';
$string['page_active'] = 'A configuração de cache forçado está ativa.';
$string['page_config_broken'] = 'Configuração de cache forçado com erro';
$string['page_config_broken_details'] = 'A mensagem de erro informada é: {$a}';
$string['page_config_ok'] = 'Configuração de cache forçado OK';
$string['page_mode'] = 'Modo: {$a}';
$string['page_not_active'] = 'A configuração de cache forçado não está ativa.';
$string['page_rulesets'] = 'Regras de cache';
$string['page_status'] = 'Situação do cache forçado';
$string['page_store'] = 'Armazenamento: {$a->name} ({$a->type})';
$string['pluginname'] = 'Cache forçado';
$string['privacy:metadata'] = 'O plugin de cache forçado não armazena nenhum dado.';
$string['rule_default_rule'] = 'Regra padrão';
$string['rule_no_rulesets'] = 'Nenhum conjunto de regras está definido para este modo. O armazenamento padrão deste modo é: {$a}.';
$string['rule_priority'] = 'Prioridade';
$string['rule_ruleset'] = 'Conjunto de regras';
$string['store_bad_name'] = 'O armazenamento número {$a} tem um nome inválido. Use letras, dígitos, espaços, hífens e sublinhados, e nenhum dos nomes dos armazenamentos padrão do core.';
$string['store_bad_type'] = 'Erro ao carregar o armazenamento {$a}. O armazenamento pode não existir ou o tipo pode estar malformado.';
$string['store_config'] = 'Nome';
$string['store_missing_fields'] = 'Erro ao ler o armazenamento {$a}: podem faltar campos ou ele pode estar malformado.';
$string['store_not_ready'] = 'Erro ao criar o armazenamento {$a}: a configuração pode estar incorreta ou sem campos obrigatórios.';
$string['store_tls_cafile_unreadable'] = 'O armazenamento {$a} ativa a criptografia, mas o "cafile" não é um arquivo legível. Aponte o "cafile" para o certificado da autoridade que assinou o certificado do servidor.';
$string['store_tls_needs_cafile'] = 'O armazenamento {$a} ativa a criptografia sem um "cafile", então o certificado do servidor não seria verificado. Defina o "cafile" com o certificado da autoridade que o assinou.';
$string['store_tls_scheme'] = 'O armazenamento {$a} indica o servidor com um esquema como tls://, que o armazenamento Redis não consegue ler. Escreva host:porta e defina "encryption" como true.';
$string['store_value'] = 'Valor';
